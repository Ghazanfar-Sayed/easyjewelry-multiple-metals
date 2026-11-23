<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbypurchaser.php — purchase totals per purchaser (user) for a date range. */
class PurchasereportbypurchaserController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $users = branch_scope(DB::table('tbl_user'), 'branch', $sessionbranch)->get();

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach ($users as $rowpurchaser) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $totalpurchase = 0;

            $base = fn () => VoidedDocument::notVoided(DB::table('tbl_bill'))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('purchaser', $rowpurchaser->userid);

            $rowpurchaseunfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalpweight) as spweight')->first();

            $metalpurchase = (float) ($rowpurchaseunfix->spweight ?? 0);
            $totalmetalpurchase = $totalmetalpurchase + $metalpurchase;

            $rowpurchasemakingfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowpurchasefix = $base()->where('billtype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencypurchase = (float) ($rowpurchasefix->stotal ?? 0) + (float) ($rowpurchasemakingfix->stotal ?? 0);
            $totalcurrencypurchase = $totalcurrencypurchase + $currencypurchase;

            $rowpurchase = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalpurchase = (float) ($rowpurchase->stotal ?? 0);
            $totaltotalpurchase = $totaltotalpurchase + $totalpurchase;

            if (report_row_is_zero([$metalpurchase], [$currencypurchase, $totalpurchase])) {
                continue;
            }

            $rows[] = compact('rowpurchaser', 'metalpurchase', 'currencypurchase', 'totalpurchase');
        }

        // Legacy footer printed the undefined $totalmetalsales / $totalcurrencysales / $totaltotalsales
        // (always 0) instead of the accumulated purchase totals. Kept as is; the real totals are
        // passed too so the coordinator can switch the footer with a one-line change.
        $totalmetalsales = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        return view('pages.purchasereportbypurchaser', compact(
            'rows', 'totalmetalpurchase', 'totalcurrencypurchase', 'totaltotalpurchase',
            'totalmetalsales', 'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
