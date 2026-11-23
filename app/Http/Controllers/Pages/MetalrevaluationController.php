<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRevaluationWriter as W;
use App\Services\MetalRates;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Revalue Metal" entry page — port-era feature, no legacy file.
 *
 * Re-weighing stock that is already on the books and re-stating its making charge. The grid is
 * loaded from a filter (branch, optional karat / item code / location) rather than built row by
 * row, because a revaluation sweeps a whole slice of stock instead of naming a few pieces.
 *
 * Saving stores a DRAFT and moves no stock; "Approve & Post" (post(), permission
 * metal_revaluation.approve) is the only step that writes stock. See
 * App\Services\MetalRevaluationWriter.
 */
class MetalrevaluationController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $karat = trim((string) $request->query('karat', ''));
        $itemId = (int) $request->query('item', 0);
        $location = (int) $request->query('location', 0);
        $loaded = $request->boolean('loaded');

        // editing a draft: its own lines are shown on top of the current stock figures
        $draftId = (int) $request->query('id', 0);
        $draft = $draftId > 0
            ? DB::table('tbl_metal_revaluation')->where('id', $draftId)->where('status', W::STATUS_DRAFT)->first()
            : null;

        $rows = [];
        $matchCount = 0;
        $overCap = false;
        $draftLines = [];

        if ($draft) {
            $branch = (int) $draft->branch;
            $karat = (string) $draft->filter_karat;
            $itemId = (int) $draft->filter_item_id;
            $location = (int) $draft->filter_location;
            $loaded = true;

            foreach (DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draftId)->get() as $line) {
                if ((int) $line->barcodeable === W::KIND_BARCODE) {
                    $draftLines[(int) $line->item_details_id] = $line;
                }
            }
        }

        if ($loaded && $branch > 0) {
            $query = $this->stockQuery($branch, $sessionbranch, $karat, $itemId, $location);
            $matchCount = (clone $query)->count();

            if ($matchCount > W::MAX_ROWS) {
                $overCap = true;
            } else {
                $rows = $query->orderBy('i.item_code')->orderBy('b.id')
                    ->selectRaw('b.id, b.barcode, b.item_id, b.description, b.purity, b.gweight,
                                 b.gweighttag, b.pweight, b.unitmaking, b.location, b.shopifyid,
                                 i.item_code, i.karat, b.unitmaking * b.gweight AS making')
                    ->get()->all();
            }
        }

        $rowrevaluationid = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_metal_revaluation'");

        return view('pages.metalrevaluation', [
            'branch' => $branch,
            // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it
            'pagebranch' => $branch,
            'rowrevaluationid' => $rowrevaluationid,
            'draft' => $draft,
            'draftLines' => $draftLines,
            'karat' => $karat,
            'karats' => MetalRates::karats(),
            'itemId' => $itemId,
            'items' => DB::table('tbl_item')->where('barcodeable', 1)->orderBy('item_code')
                ->get(['id', 'item_code', 'description']),
            'location' => $location,
            'locations' => DB::table('tbl_location')->orderBy('code')->get(['id', 'code']),
            'rows' => $rows,
            'loaded' => $loaded,
            'matchCount' => $matchCount,
            'overCap' => $overCap,
            'maxRows' => W::MAX_ROWS,
        ]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);
        validatepermission($sessionbranch, $branch);

        if (! $request->has('savemetalrevaluation')) {
            return back();
        }

        // parallel arrays, as every ported entry page posts them
        $barcodeids = (array) $request->input('revalbarcodeid', []);
        $newgweights = (array) $request->input('revalnewgweight', []);
        $newgweighttags = (array) $request->input('revalnewgweighttag', []);
        $newunitmakings = (array) $request->input('revalnewunitmaking', []);
        $newamounts = (array) $request->input('revalnewamount', []);
        $reasons = (array) $request->input('revalreason', []);

        $barcodeRows = [];

        for ($i = 0; $i < count($barcodeids); $i++) {
            $id = (int) ($barcodeids[$i] ?? 0);

            if ($id <= 0) {
                continue;
            }

            $barcodeRows[$id] = [
                'new_gweight' => $newgweights[$i] ?? null,
                'new_gweighttag' => $newgweighttags[$i] ?? null,
                'new_unitmaking' => $newunitmakings[$i] ?? null,
                'new_amount' => $newamounts[$i] ?? null,
                'reason' => (string) ($reasons[$i] ?? ''),
            ];
        }

        $header = [
            'reference' => (string) $request->input('reference', ''),
            'date' => (string) $request->input('date', ''),
            'branch' => $branch,
            'description' => (string) $request->input('description', ''),
            'filter_karat' => (string) $request->input('filter_karat', ''),
            'filter_item_id' => (int) $request->input('filter_item_id', 0),
            'filter_location' => (int) $request->input('filter_location', 0),
        ];

        $existingId = (int) $request->input('revaluationid', 0);

        $result = W::saveDraft($header, $barcodeRows, [], Legacy::userId(), $existingId ?: null);

        if ($result['over_cap']) {
            return swal_redirect('Too many rows', 'At most '.W::MAX_ROWS.' rows can be saved at once — narrow the filter.');
        }

        if ($result['id'] === 0) {
            $text = $result['invalid'] === []
                ? 'No row was changed, so nothing was saved.'
                : 'No row was saved: a gross weight of zero or less, or a negative making rate, is not a revaluation.';

            return swal_redirect('Nothing to save', $text);
        }

        $text = 'Draft saved with '.$result['lines'].' changed '.($result['lines'] === 1 ? 'row' : 'rows')
            .'. Stock is unchanged until it is approved and posted.';

        if ($result['invalid'] !== []) {
            $text .= ' '.count($result['invalid']).' row(s) were ignored for a zero or negative weight.';
        }

        return swal_redirect('Draft saved', $text, 'success', '/viewmetalrevaluation?id='.$result['id']);
    }

    /** Step 7 — the authorised apply-to-stock step. */
    public function post(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('postmetalrevaluation')) {
            return back();
        }

        if (! LegacyAccess::can('metal_revaluation.approve')) {
            return swal_redirect('Not allowed', 'You do not have permission to approve and post a revaluation.');
        }

        $id = (int) $request->query('id', $request->input('revaluationid', 0));

        $row = DB::table('tbl_metal_revaluation')->where('id', $id)->first();

        if (! $row) {
            return swal_redirect('Not found', 'That revaluation no longer exists.');
        }

        validatepermission(Legacy::sessionBranch(), (int) $row->branch);

        $result = W::post($id, Legacy::userId());

        if ($result['status'] === 'already_posted') {
            return swal_redirect('Already posted', 'This revaluation has already been applied to stock.');
        }

        $text = $result['posted'].' '.($result['posted'] === 1 ? 'row was' : 'rows were').' applied to stock.';

        if ($result['skipped'] !== []) {
            $text .= ' '.count($result['skipped']).' piece(s) were sold, on layaway or listed on Shopify'
                .' since this draft was created and were not revalued.';
        }

        if ($result['stale'] !== []) {
            $text .= ' '.count($result['stale']).' piece(s) were re-weighed by somebody else since this draft'
                .' was created and were left alone.';
        }

        $icon = ($result['skipped'] === [] && $result['stale'] === []) ? 'success' : 'warning';

        return swal_redirect('Revaluation posted', $text, $icon, '/viewmetalrevaluation?id='.$id);
    }

    /**
     * The pieces a revaluation may touch: in stock, in this branch, matching the filter.
     *
     * available / layaway / soldtoshopify all have to be clear — revaluing a sold piece would
     * silently rewrite the making profit of a closed invoice, because the Trading P&L
     * (TradingProfitService) reads the live barcode row's making. Deliberately NOT filtering `gweight != 0` the way
     * getavailableitems() does: a piece whose weight was never entered is exactly what a
     * revaluation is for.
     */
    protected function stockQuery(int $branch, int|string $sessionbranch, string $karat, int $itemId, int $location)
    {
        $query = DB::table('tbl_item_barcode as b')
            ->join('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->where('b.layaway', 0)
            ->where('b.soldtoshopify', 0)
            ->where('b.branch', $branch);

        branch_scope($query, 'b.branch', $sessionbranch);

        if ($karat !== '') {
            $query->where('i.karat', $karat);
        }

        if ($itemId > 0) {
            $query->where('b.item_id', $itemId);
        }

        if ($location > 0) {
            $query->where('b.location', $location);
        }

        return $query;
    }
}
