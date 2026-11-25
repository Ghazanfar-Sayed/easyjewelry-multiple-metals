<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbypartydetail.php — every bill of one party for a date range. */
class PurchasereportbypartydetailController extends PageController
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
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totalcurrencypurchaseprimary = 0;
        $totaltotalpurchase = 0;
        $totaltotalpurchaseprimary = 0;

        $bills = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('party', $id))
            ->get();

        foreach ($bills as $rowbill) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $currencypurchaseprimary = 0;
            $totalpurchase = 0;
            $totalpurchaseprimary = 0;

            $type = '';

            if ((int) $rowbill->billtype === 1) {
                $type = "<font color='red'>Unfix</font>";

                $metalpurchase = (float) $rowbill->totalpweight;
                $currencypurchase = (float) $rowbill->totalmaking;
                $currencypurchaseprimary = (float) $rowbill->totalmaking * (float) $rowbill->exchangerate;
            } elseif ((int) $rowbill->billtype === 2) {
                $type = "<font color='green'>Fix</font>";
                $currencypurchase = (float) $rowbill->total;
                $currencypurchaseprimary = (float) $rowbill->total * (float) $rowbill->exchangerate;
            }

            $totalpurchase = (float) $rowbill->total;
            $totalpurchaseprimary = (float) $rowbill->total * (float) $rowbill->exchangerate;

            $totalmetalpurchase = $totalmetalpurchase + $metalpurchase;
            $totalcurrencypurchase = $totalcurrencypurchase + $currencypurchase;
            $totalcurrencypurchaseprimary = $totalcurrencypurchaseprimary + $currencypurchaseprimary;
            $totaltotalpurchase = $totaltotalpurchase + $totalpurchase;
            $totaltotalpurchaseprimary = $totaltotalpurchaseprimary + $totalpurchaseprimary;

            $rows[] = compact(
                'rowbill', 'type', 'metalpurchase', 'currencypurchase', 'currencypurchaseprimary',
                'totalpurchase', 'totalpurchaseprimary'
            );
        }

        // Legacy referenced an undefined $disabled on the view button (always empty).
        $disabled = '';

        return view('pages.purchasereportbypartydetail', $tabs + compact(
            'id', 'rowparty', 'rows', 'disabled',
            'totalmetalpurchase', 'totalcurrencypurchase', 'totalcurrencypurchaseprimary',
            'totaltotalpurchase', 'totaltotalpurchaseprimary'
        ));
    }
}
