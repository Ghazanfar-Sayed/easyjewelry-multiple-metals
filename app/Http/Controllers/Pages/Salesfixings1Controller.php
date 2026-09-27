<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesfixings1.php — sales fixing report (tbl_sold_metal_fixing, all branches). */
class Salesfixings1Controller extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // legacy: "... and branch=branch and ..." (always true)
        $rownetsales = DB::table('tbl_invoice')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('invoicetype', 2)
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rowamountfixed = DB::table('tbl_sold_metal_fixing')
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = DB::table('tbl_sold_metal_fixing')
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

        return view('pages.salesfixings1', compact('rownetsales', 'rowamountfixed', 'rows', 'totalquanity', 'totalamount', 'disabled'));
    }
}
