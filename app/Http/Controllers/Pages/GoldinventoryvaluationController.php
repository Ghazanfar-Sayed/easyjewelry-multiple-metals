<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\InventoryValuationService;
use App\Services\GoldLedger\Reports\LedgerFilters;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reports > Gold Ledger > Gold Inventory Valuation (/goldinventoryvaluation) — PORT-ERA FEATURE, NO
 * LEGACY FILE (README "Gold ledger"; Filament twin App\Filament\Pages\Reports\GoldLedger\GoldInventoryValuation).
 *
 * The UNREALIZED side, kept apart from every realised figure (InventoryValuationService):
 *
 *   market value      = priced pure grams still on hand × the current pure rate
 *   historical cost   = what those grams cost (the FIFO layers they sit in, at their own rates)
 *   unrealized        = market value − historical cost
 *
 * Nothing here is posted: the layers keep their original costs, so the gain is never booked and
 * never counted again when the gold is sold later. "Save snapshot" (store()) only stores the
 * figures of this moment in tbl_ledger_valuation_snapshot and touches no layer. The making still
 * in stock is shown at its recorded cost; the Unfix obligations are a memo, not inventory.
 *
 * Filters: metal, item, karat, barcode, branch (physical stock only: the priced pool is one per
 * metal, company-wide) and the pure rate (opens on the navbar's rate as a pure-gram value).
 */
class GoldinventoryvaluationController extends GoldLedgerReportController
{
    public function index(Request $request)
    {
        [$filters, $f] = $this->ledgerFilters($request, [], false);

        $service = app(InventoryValuationService::class);
        $report = $service->summary($filters, $this->rateOverride($f['rate']));

        $layers = array_map(function (array $layer) {
            $layer['url'] = self::documentUrl($layer['source_type'], $layer['source_id']);

            return $layer;
        }, $report['layers']);

        $snapshots = $report['snapshots'];
        $users = DB::table('tbl_user')->whereIn('userid', array_unique(array_map(fn ($s) => (int) $s->user_id, $snapshots)))->pluck('username', 'userid');

        return view('pages.goldinventoryvaluation', [
            'f' => $f,
            'report' => $report,
            'layers' => $layers,
            'snapshots' => $snapshots,
            'users' => $users,
            // the box opens on the rate the report used (the current one unless another was typed)
            'rateInput' => Dec::str($report['rate'], 2),
            'branches' => $this->branches(),
            'items' => $this->items(),
            'karats' => $this->karats(),
            'query' => $this->filterQuery($f, ['metal']),
        ] + $this->common());
    }

    /** "Save snapshot": stores the valuation of this moment (immutable; touches no layer). */
    public function store(Request $request)
    {
        $metal = (int) $request->input('metal', ItemMetal::GOLD);
        $metal = in_array($metal, ItemMetal::PRICED, true) ? $metal : ItemMetal::GOLD;
        $rate = $this->rateOverride(is_string($request->input('rate')) ? trim($request->input('rate')) : '');
        $note = is_string($request->input('note')) ? trim($request->input('note')) : '';

        $back = url('/goldinventoryvaluation'.$this->filterQuery(['metal' => $metal, 'rate' => $rate ?? ''], ['metal', 'rate']));

        if ($request->has('savesnapshot')) {
            try {
                $id = app(InventoryValuationService::class)->snapshot(
                    LedgerFilters::from(['metal' => $metal]),
                    $rate,
                    $note,
                    Legacy::userId()
                );
            } catch (InvalidArgumentException $e) {
                // no rate for the metal and none typed: nothing to value the grams at
                return swal_redirect('Snapshot not saved', $e->getMessage(), 'error', $back);
            }

            return swal_redirect('Snapshot saved', 'Snapshot #'.$id.' stores the valuation of today. No cost layer was changed.', 'success', $back);
        }

        return redirect($back);
    }

    /** A typed rate above 0, else null (the current rate). */
    private function rateOverride(string $rate): ?string
    {
        return ($rate !== '' && is_numeric($rate) && (float) $rate > 0) ? $rate : null;
    }
}
