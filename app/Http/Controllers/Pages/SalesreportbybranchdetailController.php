<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbybranchdetail.php — every invoice of one branch for a date range. */
class SalesreportbybranchdetailController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');
        validatepermission(Legacy::sessionBranch(), $id);

        $rowbranch = DB::table('tbl_branch')->where('id', $id)->first();

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the metal tabs (App\Services\TradeReportMetal): "All metals" = the headers, money only;
        // a metal tab = only that metal's lines
        $tabs = TradeReportMetal::classic($id, $request->query('metal'));
        $metal = $tabs['metal'];

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('branch', $id))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $totalsales = 0;

            $type = '';

            if ((int) $rowinvoice->invoicetype === 1) {
                $type = "<font color='red'>Unfix</font>";

                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                $currencysales = (float) $rowinvoice->totalmaking;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $type = "<font color='green'>Fix</font>";
                $currencysales = (float) $rowinvoice->total;
            }

            $totalsales = (float) $rowinvoice->total;

            $totalgweight = $totalgweight + $gweight;
            $totalpweight = $totalpweight + $pweight;
            $totalcurrencysales = $totalcurrencysales + $currencysales;
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rows[] = compact('rowinvoice', 'type', 'gweight', 'pweight', 'currencysales', 'totalsales');
        }

        // Legacy referenced an undefined $disabled on the print button (always empty).
        $disabled = '';

        return view('pages.salesreportbybranchdetail', $tabs + compact(
            'id', 'rowbranch', 'rows', 'disabled',
            'totalpweight', 'totalgweight', 'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
