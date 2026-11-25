<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesreportbypartydetail.php — every invoice of one party for a date range. */
class SalesreportbypartydetailController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');
        // Legacy compares the session branch with the party id (kept as is).
        validatepermission(Legacy::sessionBranch(), $id);

        $rowparty = DB::table('tbl_party')->where('id', $id)->first();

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
        $totalcurrencysalesprimary = 0;
        $totaltotalsales = 0;
        $totaltotalsalesprimary = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('party', $id))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $currencysalesprimary = 0;
            $totalsales = 0;
            $totalsalesprimary = 0;

            $type = '';

            if ((int) $rowinvoice->invoicetype === 1) {
                $type = "<font color='red'>Unfix</font>";

                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                $currencysales = (float) $rowinvoice->totalmaking;
                $currencysalesprimary = (float) $rowinvoice->totalmaking * (float) $rowinvoice->exchangerate;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $type = "<font color='green'>Fix</font>";
                $currencysales = (float) $rowinvoice->total;
                $currencysalesprimary = (float) $rowinvoice->total * (float) $rowinvoice->exchangerate;
            }

            $totalsales = (float) $rowinvoice->total;
            $totalsalesprimary = (float) $rowinvoice->total * (float) $rowinvoice->exchangerate;

            $totalgweight = $totalgweight + $gweight;
            $totalpweight = $totalpweight + $pweight;
            $totalcurrencysales = $totalcurrencysales + $currencysales;
            $totalcurrencysalesprimary = $totalcurrencysalesprimary + $currencysalesprimary;
            $totaltotalsales = $totaltotalsales + $totalsales;
            $totaltotalsalesprimary = $totaltotalsalesprimary + $totalsalesprimary;

            $rows[] = compact(
                'rowinvoice', 'type', 'gweight', 'pweight',
                'currencysales', 'currencysalesprimary', 'totalsales', 'totalsalesprimary'
            );
        }

        // Legacy referenced an undefined $disabled on the print button (always empty).
        $disabled = '';

        return view('pages.salesreportbypartydetail', $tabs + compact(
            'id', 'rowparty', 'rows', 'disabled',
            'totalpweight', 'totalgweight', 'totalcurrencysales', 'totalcurrencysalesprimary',
            'totaltotalsales', 'totaltotalsalesprimary'
        ));
    }
}
