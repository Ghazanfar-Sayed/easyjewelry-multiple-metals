<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\SalesFixingMetal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of salesfixing2.php — sales fixing report (tbl_sold_metal_fixing + purchases, branches 2 & 4).
 *
 * Added with the metal types: a tab per metal (?metal=, App\Support\MetalTabs without "All metals",
 * Gold first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one
 * metal there are no tabs and the page is as before.
 * A sales fixing (tbl_sold_metal_fixing) stores no metal: it is Gold's.
 */
class Salesfixing2Controller extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the open metal tab (Gold by default; no tabs with one metal)
        $metalTabs = MetalTabs::make(Legacy::sessionBranch(), $request->query('metal'));
        $metal = $metalTabs->metal() ?? Metal::GOLD;

        $rownetsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        $rownetpurchase = SalesFixingMetal::net('tbl_bill', $metal, fn ($q) => $q
            ->where('billtype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        // legacy: "... where branch=branch and ..." (always true)
        $rowamountfixed = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

        [$totalin, $totalout] = $this->makingTotals($fromdate, $todate, $metal);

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

        return view('pages.salesfixing2', compact(
            'rownetsales', 'rownetpurchase', 'rowamountfixed', 'rows', 'totalin', 'totalout', 'totalquanity', 'totalamount', 'disabled', 'metalTabs'
        ));
    }

    /** The "Net Making Cost / Sold" loop of salesfixing2.php (all branches), of the lines of $metal. */
    private function makingTotals(string $fromdate, string $todate, int $metal): array
    {
        // the lines whose item is of the open metal
        $items = SalesFixingMetal::makingLines(DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0)
            ->select('t1.*'), $metal)
            ->get();

        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        $totalout = 0;
        $totalin = 0;

        foreach ($items as $rowitem) {
            $rowbarcode = DB::table('tbl_item_barcode')
                ->select('item_id', 'barcode', 'in_type', 'in_ref_id', 'out_ref_id', 'gweight', 'pweight', 'unitmaking')
                ->where('id', $rowitem->item_details_id)
                ->first();

            if (! $rowbarcode) {
                continue;
            }

            $name = 'No name';
            $inhreflink = '';
            if ($rowbarcode->in_type == 1) {
                $name = 'Metal Purchase';
                $inhreflink = 'editbillwholesale';
            } elseif ($rowbarcode->in_type == 3) {
                $name = 'Metal Exchange';
                $inhreflink = 'editexchangemetal';
            } elseif ($rowbarcode->in_type == 4) {
                $name = 'Metal Opening';
            } elseif ($rowbarcode->in_type == 7) {
                $name = 'Metal Sales Return';
            }

            $qty = 1;
            $pweight = $rowbarcode->pweight;
            $gweight = $rowbarcode->gweight;

            $totalqty = $totalqty + $qty;
            $totalpweight = $totalpweight + $pweight;
            $totalgweight = $totalgweight + $gweight;
            $totalamount = $totalamount + ($rowitem->totalmaking - ($rowbarcode->unitmaking * $gweight));

            $totalout = $totalout + $rowitem->totalmaking;
            $totalin = $totalin + ($rowbarcode->unitmaking * $gweight);
        }

        return [$totalin, $totalout];
    }
}
