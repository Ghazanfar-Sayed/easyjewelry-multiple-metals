<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbysalesmandetail.php — every invoice of one salesman for a date range. */
class SalesreportbysalesmandetailController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        // Legacy named this $rowuser (shadowing the logged-in user); renamed to keep the layout's $rowuser intact.
        // The salesman is a tbl_salesman row now (legacy: tbl_user).
        $rowsalesman = DB::table('tbl_salesman')->where('id', $id)->first();

        validatepermission(Legacy::sessionBranch(), $rowsalesman->branch ?? null);

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the metal tabs (App\Services\TradeReportMetal): "All metals" = the headers, money only;
        // a metal tab = only that metal's lines
        $tabs = TradeReportMetal::classic(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $tabs['metal'];

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalgweightfix = 0;
        $totalpweightfix = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('salesman', $id))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $gweightfix = 0;
            $pweightfix = 0;
            $currencysales = 0;
            $totalsales = 0;

            $type = '';

            if ((int) $rowinvoice->invoicetype === 1) {
                $type = "<font color='red'>Unfix</font>";

                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                $currencysales = (float) $rowinvoice->subtotalmaking;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $type = "<font color='green'>Fix</font>";
                $currencysales = (float) $rowinvoice->total;

                $pweightfix = (float) $rowinvoice->totalpweight;
                $gweightfix = (float) $rowinvoice->totalgweight;
            }

            $totalsales = (float) $rowinvoice->total;

            $totalgweight = $totalgweight + $gweight;
            $totalpweight = $totalpweight + $pweight;
            $totalgweightfix = $totalgweightfix + $gweightfix;
            $totalpweightfix = $totalpweightfix + $pweightfix;
            $totalcurrencysales = $totalcurrencysales + $currencysales;
            $totaltotalsales = $totaltotalsales + $totalsales;

            $rows[] = compact('rowinvoice', 'type', 'gweight', 'pweight', 'gweightfix', 'pweightfix', 'currencysales', 'totalsales');
        }

        // Legacy referenced an undefined $disabled on the print button (always empty).
        $disabled = '';

        return view('pages.salesreportbysalesmandetail', $tabs + compact(
            'id', 'rowsalesman', 'rows', 'disabled',
            'totalpweight', 'totalgweight', 'totalgweightfix', 'totalpweightfix',
            'totalcurrencysales', 'totaltotalsales'
        ));
    }
}
