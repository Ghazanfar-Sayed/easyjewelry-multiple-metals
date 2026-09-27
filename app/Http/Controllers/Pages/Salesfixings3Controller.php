<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesfixings3.php — per-branch sales fixing report (tbl_fix_metal buy/sell split). */
class Salesfixings3Controller extends PageController
{
    public function index(Request $request)
    {
        // legacy read $_GET['branch'] with no validatepermission() call
        $branch = (int) $request->query('branch', 0);

        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $rownetsales = DB::table('tbl_invoice')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('invoicetype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rownetpurchase = DB::table('tbl_bill')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('billtype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rowamountfixed = DB::table('tbl_fix_metal')
            ->selectRaw('sum(amount * exchangerate) as amountfixed, sum(pweight) as quantityrebought')
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate])
            ->where('type', 0)
            ->first();

        $rowamountfixeds = DB::table('tbl_fix_metal')
            ->selectRaw('sum(amount * exchangerate) as amountfixed, sum(pweight) as quantityrebought')
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate])
            ->where('type', 1)
            ->first();

        $fixings = DB::table('tbl_fix_metal')
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

        [$totalin, $totalout] = $this->makingTotals($fromdate, $todate, $branch);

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
            'totalin', 'totalout', 'totalquanity', 'totalamount'
        ) + ['pagebranch' => $branch]);
    }

    /** The "Net Making Cost / Sold" loop of salesfixings3.php (single branch). */
    private function makingTotals(string $fromdate, string $todate, int $branch): array
    {
        $items = DB::select(
            'SELECT t1.* FROM tbl_invoice_details t1 JOIN tbl_invoice t2 ON t1.invoice_id = t2.id WHERE t2.date BETWEEN ? AND ? AND t1.item_details_id != 0 AND t2.branch = ?',
            [$fromdate, $todate, $branch]
        );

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
