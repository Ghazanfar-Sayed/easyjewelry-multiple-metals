<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbyparty.php — purchase totals per party for a date range. */
class PurchasereportbypartyController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)->get();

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

        // every party's bill sums in one grouped query (was 7 queries per party)
        $sums = VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->selectRaw('party,
                sum(case when billtype = 1 then totalpweight end) as spweight,
                sum(case when billtype = 1 then totalmaking end) as smakingfix,
                sum(case when billtype = 2 then total end) as sfix,
                sum(total) as stotal,
                sum(case when billtype = 1 then totalmaking * exchangerate end) as smakingfixprimary,
                sum(case when billtype = 2 then total * exchangerate end) as sfixprimary,
                sum(total * exchangerate) as stotalprimary')
            ->groupBy('party')
            ->get()
            ->keyBy('party');

        foreach ($parties as $rowparty) {
            $sum = $sums[$rowparty->id] ?? null;

            $metalpurchase = (float) ($sum->spweight ?? 0);
            $totalmetalpurchase = $totalmetalpurchase + $metalpurchase;

            $currencypurchase = (float) ($sum->sfix ?? 0) + (float) ($sum->smakingfix ?? 0);
            $totalcurrencypurchase = $totalcurrencypurchase + $currencypurchase;

            $totalpurchase = (float) ($sum->stotal ?? 0);
            $totaltotalpurchase = $totaltotalpurchase + $totalpurchase;

            $currencypurchaseprimary = (float) ($sum->sfixprimary ?? 0) + (float) ($sum->smakingfixprimary ?? 0);

            $totalpurchaseprimary = (float) ($sum->stotalprimary ?? 0);

            // the legacy page listed every party, even one without a single bill; this one does not
            if (report_row_is_zero([$metalpurchase], [$currencypurchase, $currencypurchaseprimary, $totalpurchase, $totalpurchaseprimary])) {
                continue;
            }

            $rows[] = compact(
                'rowparty', 'metalpurchase', 'currencypurchase', 'currencypurchaseprimary',
                'totalpurchase', 'totalpurchaseprimary'
            );
        }

        return view('pages.purchasereportbyparty', $tabs + compact(
            'rows', 'totalmetalpurchase', 'totalcurrencypurchase', 'totaltotalpurchase'
        ));
    }
}
