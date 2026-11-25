<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbybranch.php — purchase totals per branch for a date range. */
class PurchasereportbybranchController extends PageController
{
    public function index(Request $request)
    {
        // Legacy: a branch-restricted user is sent straight to his own branch's detail page.
        if (Legacy::branch() != 0) {
            return redirect('/purchasereportbybranchdetail?id='.Legacy::branch().(filled($request->query('metal')) ? '&metal='.urlencode((string) $request->query('metal')) : ''));
        }

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the metal tabs (App\Services\TradeReportMetal): "All metals" = the headers, money only;
        // a metal tab = only that metal's lines
        $tabs = TradeReportMetal::classic(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $tabs['metal'];

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $totalpurchase = 0;

            $base = fn () => VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $metal, $fromdate, $todate))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('branch', $rowbranch->id);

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

            $rows[] = compact('rowbranch', 'metalpurchase', 'currencypurchase', 'totalpurchase');
        }

        return view('pages.purchasereportbybranch', $tabs + compact(
            'rows', 'totalmetalpurchase', 'totalcurrencypurchase', 'totaltotalpurchase'
        ));
    }
}
