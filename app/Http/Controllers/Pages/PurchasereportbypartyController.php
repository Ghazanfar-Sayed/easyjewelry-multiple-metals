<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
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

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach ($parties as $rowparty) {
            $metalpurchase = 0;
            $currencypurchase = 0;
            $totalpurchase = 0;
            $currencypurchaseprimary = 0;
            $totalpurchaseprimary = 0;

            $base = fn () => DB::table('tbl_bill')
                ->whereBetween('date', [$fromdate, $todate])
                ->where('party', $rowparty->id);

            $rowpurchaseunfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalpweight) as spweight')->first();

            $metalpurchase = (float) ($rowpurchaseunfix->spweight ?? 0);
            $totalmetalpurchase = $totalmetalpurchase + $metalpurchase;

            $rowpurchasemakingfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking) as stotal')->first();

            $rowpurchasefix = $base()->where('billtype', 2)
                ->selectRaw('sum(total) as stotal')->first();

            $currencypurchase = (float) ($rowpurchasefix->stotal ?? 0) + (float) ($rowpurchasemakingfix->stotal ?? 0);
            $totalcurrencypurchase = $totalcurrencypurchase + $currencypurchase;

            $rowpurchase = $base()->selectRaw('sum(total) as stotal')->first();

            $totalpurchase = (float) ($rowpurchase->stotal ?? 0);
            $totaltotalpurchase = $totaltotalpurchase + $totalpurchase;

            $rowpurchasemakingfixprimary = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowpurchasefixprimary = $base()->where('billtype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencypurchaseprimary = (float) ($rowpurchasefixprimary->stotal ?? 0) + (float) ($rowpurchasemakingfixprimary->stotal ?? 0);

            $rowpurchaseprimary = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalpurchaseprimary = (float) ($rowpurchaseprimary->stotal ?? 0);

            $rows[] = compact(
                'rowparty', 'metalpurchase', 'currencypurchase', 'currencypurchaseprimary',
                'totalpurchase', 'totalpurchaseprimary'
            );
        }

        return view('pages.purchasereportbyparty', compact(
            'rows', 'totalmetalpurchase', 'totalcurrencypurchase', 'totaltotalpurchase'
        ));
    }
}
