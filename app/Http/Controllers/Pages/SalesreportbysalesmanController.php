<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbysalesman.php — sales totals per salesman (tbl_salesman, the legacy page listed users) for a date range. */
class SalesreportbysalesmanController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $salesmen = branch_scope(DB::table('tbl_salesman'), 'branch', $sessionbranch)->orderBy('id')->get();

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalgweightfix = 0;
        $totalpweightfix = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        foreach ($salesmen as $rowsalesman) {
            $gweight = 0;
            $pweight = 0;
            $gweightfix = 0;
            $pweightfix = 0;
            $currencysales = 0;
            $totalsales = 0;

            $base = fn () => VoidedDocument::notVoided(DB::table('tbl_invoice'))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('salesman', $rowsalesman->id);

            $rowsalesunfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            $pweight = (float) ($rowsalesunfix->spweight ?? 0);
            $totalpweight = $totalpweight + $pweight;

            $gweight = (float) ($rowsalesunfix->sgweight ?? 0);
            $totalgweight = $totalgweight + $gweight;

            $rowsalesmakingfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowsalesfix = $base()->where('invoicetype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencysales = (float) ($rowsalesfix->stotal ?? 0) + (float) ($rowsalesmakingfix->stotal ?? 0);
            $totalcurrencysales = $totalcurrencysales + $currencysales;

            $rowsalesfixg = $base()->where('invoicetype', 2)
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            $pweightfix = (float) ($rowsalesfixg->spweight ?? 0);
            // Legacy: "$totalpweightfix = $totalpweight + $pwepweightfixight;" (typo → undefined = 0),
            // i.e. the footer "P.Weight Amount Fix" equals the running unfix P.Weight total. Kept as is.
            $totalpweightfix = $totalpweight + 0;

            $gweightfix = (float) ($rowsalesfixg->sgweight ?? 0);
            // Legacy: "$totalgweightfix = $totalgweight + $gweightfix;" (not accumulated). Kept as is.
            $totalgweightfix = $totalgweight + $gweightfix;

            $rowsales = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalsales = (float) ($rowsales->stotal ?? 0);
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rows[] = compact('rowsalesman', 'gweight', 'pweight', 'gweightfix', 'pweightfix', 'currencysales', 'totalsales');
        }

        return view('pages.salesreportbysalesman', compact(
            'rows', 'totalpweight', 'totalgweight', 'totalgweightfix', 'totalpweightfix',
            'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
