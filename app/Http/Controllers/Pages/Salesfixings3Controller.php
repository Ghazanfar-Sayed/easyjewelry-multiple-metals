<?php

namespace App\Http\Controllers\Pages;

use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\SalesFixingMetal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of salesfixings3.php — per-branch sales fixing report (tbl_fix_metal buy/sell split).
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs without "All metals",
 * Gold first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one
 * metal there are no tabs and the page is as before.
 */
class Salesfixings3Controller extends PageController
{
    public function index(Request $request)
    {
        // legacy read $_GET['branch'] with no validatepermission() call
        $branch = (int) $request->query('branch', 0);

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // the open metal tab: the metals of the page's branch (Gold by default; no tabs with one metal)
        $metalTabs = MetalTabs::make($branch, $request->query('metal'));
        $metal = $metalTabs->metal() ?? Metal::GOLD;

        $rownetsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]));

        $rownetpurchase = SalesFixingMetal::net('tbl_bill', $metal, fn ($q) => $q
            ->where('billtype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]));

        // the fixings of the open metal (an old fixing of a mixed document: that metal's part)
        $fixings = SalesFixingMetal::fixings(DB::table('tbl_fix_metal')
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]), $metal);

        $fixed = fn (int $type) => (object) [
            'amountfixed' => $fixings->where('type', $type)->sum(fn ($f) => (float) $f->amount * (float) $f->exchangerate),
            'quantityrebought' => $fixings->where('type', $type)->sum(fn ($f) => (float) $f->pweight),
        ];
        $rowamountfixed = $fixed(0);
        $rowamountfixeds = $fixed(1);

        [$totalin, $totalout] = $this->makingTotals($fromdate, $todate, $branch, $metal);

        $rows = [];
        $totalquanity = 0;
        $totalamount = 0;

        foreach ($fixings as $rowamountfixedrow) {
            if ((int) $rowamountfixedrow->type == 1) {
                $totalquanity -= $rowamountfixedrow->pweight;
                $totalamount += $rowamountfixedrow->amount * $rowamountfixedrow->exchangerate;
                $type = 'Sell (Metal to Currency)';
            } else {
                $totalquanity += $rowamountfixedrow->pweight;
                $totalamount -= $rowamountfixedrow->amount * $rowamountfixedrow->exchangerate;
                $type = 'Buy (Currency to Metal)';
            }

            $rows[] = [
                'fix' => $rowamountfixedrow,
                'type' => $type,
                'partyname' => fetchpartyname($rowamountfixedrow->party),
                'currencyabb' => fetchcurrencyabb($rowamountfixedrow->currency),
                'creator' => fetchusername($rowamountfixedrow->creator),
                'branchname' => fetchbranchname($rowamountfixedrow->branch),
            ];
        }

        return view('pages.salesfixings3', compact(
            'branch', 'rownetsales', 'rownetpurchase', 'rowamountfixed', 'rowamountfixeds', 'rows',
            'totalin', 'totalout', 'totalquanity', 'totalamount', 'metalTabs'
        ) + ['pagebranch' => $branch]);
    }

    /** The "Net Making Cost / Sold" loop of salesfixings3.php (single branch), of the lines of $metal. */
    private function makingTotals(string $fromdate, string $todate, int $branch, int $metal): array
    {
        // the lines whose item is of the open metal
        $items = SalesFixingMetal::makingLines(DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0)
            ->where('t2.branch', $branch)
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
