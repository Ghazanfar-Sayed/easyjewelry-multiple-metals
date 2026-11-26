<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\SalesFixingMetal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of salesfixings1.php — sales fixing report (tbl_sold_metal_fixing, all branches).
 *
 * Added with the metal types: a tab per metal (?metal=, App\Support\MetalTabs without "All metals",
 * Gold first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one
 * metal there are no tabs and the page is as before.
 * A sales fixing (tbl_sold_metal_fixing) stores no metal: it is Gold's.
 */
class Salesfixings1Controller extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the open metal tab (Gold by default; no tabs with one metal)
        $metalTabs = MetalTabs::make(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $metalTabs->metal() ?? Metal::GOLD;

        // legacy: "... and branch=branch and ..." (always true)
        $rownetsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->whereBetween('date', [$fromdate, $todate]));

        $rowamountfixed = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

        $rows = [];
        $totalquanity = 0;
        $totalamount = 0;
        $disabled = ''; // legacy referenced an undefined $disabled

        foreach ($fixings as $rowamountfixedrow) {
            $totalquanity += $rowamountfixedrow->quantity;
            $totalamount += $rowamountfixedrow->amount;

            $rows[] = [
                'fix' => $rowamountfixedrow,
                'partyname' => fetchpartyname($rowamountfixedrow->party),
                'creator' => fetchusername($rowamountfixedrow->creator),
            ];
        }

        return view('pages.salesfixings1', compact('rownetsales', 'rowamountfixed', 'rows', 'totalquanity', 'totalamount', 'disabled', 'metalTabs'));
    }
}
