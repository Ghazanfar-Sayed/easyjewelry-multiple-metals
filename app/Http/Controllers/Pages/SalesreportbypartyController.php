<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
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

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        foreach ($parties as $rowparty) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $totalsales = 0;
            $currencysalesprimary = 0;
            $totalsalesprimary = 0;

            $base = fn () => DB::table('tbl_invoice')
                ->whereBetween('date', [$fromdate, $todate])
                ->where('party', $rowparty->id);

            $rowsalesunfix = $base()
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            $pweight = (float) ($rowsalesunfix->spweight ?? 0);
            $totalpweight = $totalpweight + $pweight;

            $gweight = (float) ($rowsalesunfix->sgweight ?? 0);
            $totalgweight = $totalgweight + $gweight;

            $rowsalesmakingfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalmaking) as stotal')->first();

            $rowsalesfix = $base()->where('invoicetype', 2)
                ->selectRaw('sum(total) as stotal')->first();

            $currencysales = (float) ($rowsalesfix->stotal ?? 0) + (float) ($rowsalesmakingfix->stotal ?? 0);
            $totalcurrencysales = $totalcurrencysales + $currencysales;

            $rowsales = $base()->selectRaw('sum(total) as stotal')->first();

            $totalsales = (float) ($rowsales->stotal ?? 0);
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rowsalesmakingfixprimary = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowsalesfixprimary = $base()->where('invoicetype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencysalesprimary = (float) ($rowsalesfixprimary->stotal ?? 0) + (float) ($rowsalesmakingfixprimary->stotal ?? 0);

            $rowsalesprimary = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalsalesprimary = (float) ($rowsalesprimary->stotal ?? 0);

            // Legacy skips the row only after the footer totals were already accumulated.
            if ($gweight == 0 && $pweight == 0 && $currencysalesprimary == 0) {
                continue;
            }

            $rows[] = compact('rowparty', 'gweight', 'pweight', 'currencysalesprimary');
        }

        return view('pages.salesreportbyparty', compact(
            'type', 'rows', 'totalpweight', 'totalgweight', 'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
