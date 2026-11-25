<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbyparty.php — sales totals per party (optionally by party type). */
class SalesreportbypartyController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        // Legacy: $typesql = "type" (type = type, i.e. every type) unless ?type= is a non-zero value.
        $type = '';
        $typesql = 'type';

        $gettype = $request->query('type');
        if ($gettype !== null && $gettype != '' && $gettype != 0) {
            $type = (int) $gettype;
            $typesql = (int) $gettype;
        }

        $parties = branch_scope(
            branch_scope(DB::table('tbl_party'), 'type', $typesql),
            'branch',
            $sessionbranch
        )->get();

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the metal tabs (App\Services\TradeReportMetal): "All metals" = the headers, money only;
        // a metal tab = only that metal's lines
        $tabs = TradeReportMetal::classic(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $tabs['metal'];

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        // every party's invoice sums in one grouped query (was 7 queries per party)
        $sums = VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->selectRaw('party,
                sum(totalpweight) as spweight, sum(totalgweight) as sgweight,
                sum(case when invoicetype = 1 then totalmaking end) as smakingfix,
                sum(case when invoicetype = 2 then total end) as sfix,
                sum(total) as stotal,
                sum(case when invoicetype = 1 then totalmaking * exchangerate end) as smakingfixprimary,
                sum(case when invoicetype = 2 then total * exchangerate end) as sfixprimary')
            ->groupBy('party')
            ->get()
            ->keyBy('party');

        foreach ($parties as $rowparty) {
            $sum = $sums[$rowparty->id] ?? null;

            $pweight = (float) ($sum->spweight ?? 0);
            $totalpweight = $totalpweight + $pweight;

            $gweight = (float) ($sum->sgweight ?? 0);
            $totalgweight = $totalgweight + $gweight;

            $currencysales = (float) ($sum->sfix ?? 0) + (float) ($sum->smakingfix ?? 0);
            $totalcurrencysales = $totalcurrencysales + $currencysales;

            $totalsales = (float) ($sum->stotal ?? 0);
            $totaltotalsales = $totaltotalsales + $totalsales;

            $currencysalesprimary = (float) ($sum->sfixprimary ?? 0) + (float) ($sum->smakingfixprimary ?? 0);

            // Legacy skips the row only after the footer totals were already accumulated.
            if ($gweight == 0 && $pweight == 0 && $currencysalesprimary == 0) {
                continue;
            }

            $rows[] = compact('rowparty', 'gweight', 'pweight', 'currencysalesprimary');
        }

        return view('pages.salesreportbyparty', $tabs + compact(
            'type', 'rows', 'totalpweight', 'totalgweight', 'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
