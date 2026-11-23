<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbybranch.php — sales totals per branch for a date range. */
class SalesreportbybranchController extends PageController
{
    public function index(Request $request)
    {
        // Legacy: a branch-restricted user is sent straight to his own branch's detail page.
        if (Legacy::branch() != 0) {
            return redirect('/salesreportbybranchdetail?id='.Legacy::branch());
        }

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $totalsales = 0;

            $base = fn () => VoidedDocument::notVoided(DB::table('tbl_invoice'))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('branch', $rowbranch->id);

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

            $rowsales = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalsales = (float) ($rowsales->stotal ?? 0);
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rows[] = compact('rowbranch', 'gweight', 'pweight', 'currencysales', 'totalsales');
        }

        return view('pages.salesreportbybranch', compact(
            'rows', 'totalpweight', 'totalgweight', 'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
