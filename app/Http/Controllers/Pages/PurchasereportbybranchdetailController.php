<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of purchasereportbybranchdetail.php — every bill of one branch for a date range. */
class PurchasereportbybranchdetailController extends PageController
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
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        $bills = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $metal, $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('branch', $id))
            ->get();

        foreach ($bills as $rowbill) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $totalpurchase = 0;

            $type = '';

            if ((int) $rowbill->billtype === 1) {
                $type = "<font color='red'>Unfix</font>";

                $metalpurchase = (float) $rowbill->totalpweight;
                $currencypurchase = (float) $rowbill->totalmaking;
            } elseif ((int) $rowbill->billtype === 2) {
                $type = "<font color='green'>Fix</font>";
                $currencypurchase = (float) $rowbill->total;
            }

            $totalpurchase = (float) $rowbill->total;

            $totalmetalpurchase = $totalmetalpurchase + $metalpurchase;
            $totalcurrencypurchase = $totalcurrencypurchase + $currencypurchase;
            $totaltotalpurchase = $totaltotalpurchase + $totalpurchase;

            $rows[] = compact('rowbill', 'type', 'metalpurchase', 'currencypurchase', 'totalpurchase');
        }

        // Legacy referenced an undefined $disabled on the view button (always empty).
        $disabled = '';

        return view('pages.purchasereportbybranchdetail', $tabs + compact(
            'id', 'rowbranch', 'rows', 'disabled',
            'totalmetalpurchase', 'totalcurrencypurchase', 'totaltotalpurchase'
        ));
    }
}
