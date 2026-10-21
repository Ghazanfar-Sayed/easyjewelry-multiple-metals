<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRates;
use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Revalue Non-Barcoded Metal" entry page — port-era feature, no legacy file.
 *
 * The Non-Barcodes half of the revaluation spec, and the sibling of
 * Pages\MetalrevaluationController: same document (tbl_metal_revaluation), same two-stage
 * draft / Approve & Post split, same writer, same bulk making tool — but the grid loads
 * NON-barcoded stock, so a row is one AGGREGATE per item + branch rather than one piece.
 *
 * It is a separate page rather than a second section of the barcode grid because the two kinds
 * share only half their columns: non-barcoded stock has no barcode, no printed tag weight, no
 * location and no Shopify id, but it does have a piece count. Keeping them apart also means the
 * two POST families (`revalbarcodeid[]` vs `revalitemid[]`) can never be read across each other —
 * which matters, because a tbl_item_barcode.id and a tbl_item.id can be the same integer.
 *
 * Saving stores a DRAFT and moves no stock; "Approve & Post" (shared with the barcode page,
 * MetalrevaluationController::post(), permission metal_revaluation.approve) is the only step that
 * writes stock. See App\Services\MetalRevaluationWriter.
 */
class MetalrevaluationnonbarcodeController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $karat = trim((string) $request->query('karat', ''));
        $itemId = (int) $request->query('item', 0);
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
            $loaded = true;

            // a non-barcoded line is an aggregate per item + branch, and the document is
            // single-branch, so the item id alone identifies it (item_details_id is always 0)
            foreach (DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draftId)->get() as $line) {
                if ((int) $line->barcodeable === W::KIND_NONBARCODE) {
                    $draftLines[(int) $line->item_id] = $line;
                }
            }
        }

        if ($loaded && $branch > 0) {
            $query = $this->stockQuery($branch, $sessionbranch, $karat, $itemId);

            // NOT (clone $query)->count(): the query is grouped, so count() would return the size
            // of the FIRST group instead of the number of groups, and would ignore the HAVING.
            $matchCount = (int) DB::query()->fromSub((clone $query), 'nb')->count();

            if ($matchCount > W::MAX_ROWS) {
                $overCap = true;
            } else {
                $rows = $query->get()->all();
            }
        }

        $rowrevaluationid = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_metal_revaluation'");

        return view('pages.metalrevaluationnonbarcode', [
            'branch' => $branch,
            // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it
            'pagebranch' => $branch,
            'rowrevaluationid' => $rowrevaluationid,
            'draft' => $draft,
            'draftLines' => $draftLines,
            'karat' => $karat,
            'karats' => MetalRates::karats(),
            'itemId' => $itemId,
            'items' => DB::table('tbl_item')->where('barcodeable', W::KIND_NONBARCODE)->orderBy('item_code')
                ->get(['id', 'item_code', 'description']),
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

        // Parallel arrays, as every ported entry page posts them. Deliberately NOT the barcode
        // page's names: the two id spaces overlap, so a shared input family would let one loop
        // read a tbl_item.id as a tbl_item_barcode.id. There is no tag weight here.
        $itemids = (array) $request->input('revalitemid', []);
        $newgweights = (array) $request->input('revalnbnewgweight', []);
        $newunitmakings = (array) $request->input('revalnbnewunitmaking', []);
        $newamounts = (array) $request->input('revalnbnewamount', []);
        $reasons = (array) $request->input('revalnbreason', []);

        $itemRows = [];

        for ($i = 0; $i < count($itemids); $i++) {
            $id = (int) ($itemids[$i] ?? 0);

            // one aggregate per item, so a repeated id is the same row: the first one wins
            if ($id <= 0 || isset($itemRows[$id])) {
                continue;
            }

            $itemRows[$id] = [
                'new_gweight' => $newgweights[$i] ?? null,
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
            // non-barcoded stock has no location, so this filter is never set from this page
            'filter_location' => 0,
        ];

        $existingId = (int) $request->input('revaluationid', 0);

        $result = W::saveDraft($header, [], $itemRows, Legacy::userId(), $existingId ?: null);

        if ($result['over_cap']) {
            return swal_redirect('Too many rows', 'At most '.W::MAX_ROWS.' rows can be saved at once — narrow the filter.');
        }

        if ($result['id'] === 0) {
            $text = $result['invalid'] === []
                ? 'No row was changed, so nothing was saved.'
                : 'No row was saved: a gross weight of zero or less, a negative making rate, or no stock on hand, is not a revaluation.';

            return swal_redirect('Nothing to save', $text);
        }

        $text = 'Draft saved with '.$result['lines'].' changed '.($result['lines'] === 1 ? 'row' : 'rows')
            .'. Stock is unchanged until it is approved and posted.';

        if ($result['invalid'] !== []) {
            $text .= ' '.count($result['invalid']).' row(s) were ignored for a zero or negative weight, or for having no stock on hand.';
        }

        return swal_redirect('Draft saved', $text, 'success', '/viewmetalrevaluation?id='.$result['id']);
    }

    /**
     * The non-barcoded stock a revaluation may touch: ONE AGGREGATE per item in this branch.
     *
     * "Stock of item X in branch Y" is a SUM, not a row — the legacy rule leaves a second
     * signed-delta row behind whenever it cannot adjust in place — so the grid groups, the making
     * figure is SUM(unitmaking * rem_gweight) and the displayed rate is its weighted average.
     * That is exactly what MetalRevaluationWriter::nonBarcodeLine() re-reads when the draft is
     * saved, so the Old columns and the stored line can never disagree.
     *
     * Deliberately NOT fetchavailabilitynonbarcodes(): that helper derives stock from the eleven
     * transaction tables, which is a different number from the balance this page writes to.
     *
     * There is no available / layaway / soldtoshopify triple (an aggregate carries no such flags)
     * and no location filter (tbl_item has no location column — a location is a per-piece idea).
     * Items with nothing on hand are excluded: a rate on no weight is not a revaluation, and the
     * writer would refuse the line anyway.
     */
    protected function stockQuery(int $branch, int|string $sessionbranch, string $karat, int $itemId)
    {
        $query = DB::table('tbl_item_nonbarcode as n')
            ->join('tbl_item as i', 'i.id', '=', 'n.item_id')
            // exactly 2, never <> 1: BranchStock documents that other values exist and hold nothing
            ->where('i.barcodeable', W::KIND_NONBARCODE)
            ->where('n.branch', $branch);

        branch_scope($query, 'n.branch', $sessionbranch);

        if ($karat !== '') {
            $query->where('i.karat', $karat);
        }

        if ($itemId > 0) {
            $query->where('n.item_id', $itemId);
        }

        return $query
            ->groupBy('n.item_id', 'i.item_code', 'i.karat', 'i.description', 'i.actual_purity')
            ->havingRaw('COALESCE(SUM(n.rem_gweight), 0) > 0')
            ->orderBy('i.item_code')
            ->selectRaw('n.item_id AS id, i.item_code, i.karat, i.description,
                         i.actual_purity AS purity,
                         COALESCE(SUM(n.rem_qty),0) AS quantity,
                         COALESCE(SUM(n.rem_gweight),0) AS gweight,
                         COALESCE(SUM(n.rem_pweight),0) AS pweight,
                         COALESCE(SUM(n.unitmaking * n.rem_gweight),0) AS making,
                         COALESCE(SUM(n.unitmaking * n.rem_gweight),0)
                             / NULLIF(SUM(n.rem_gweight),0) AS unitmaking,
                         COUNT(n.id) AS stock_rows');
    }
}
