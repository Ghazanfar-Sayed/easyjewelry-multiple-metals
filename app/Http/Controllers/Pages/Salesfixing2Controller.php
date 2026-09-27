<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of salesfixing2.php — sales fixing report (tbl_sold_metal_fixing + purchases, branches 2 & 4). */
class Salesfixing2Controller extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $rownetsales = DB::table('tbl_invoice')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('invoicetype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $rownetpurchase = DB::table('tbl_bill')
            ->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')
            ->where('billtype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        // legacy: "... where branch=branch and ..." (always true)
        $rowamountfixed = DB::table('tbl_sold_metal_fixing')
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = DB::table('tbl_sold_metal_fixing')
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

        [$totalin, $totalout] = $this->makingTotals($fromdate, $todate);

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
            'rownetsales', 'rownetpurchase', 'rowamountfixed', 'rows', 'totalin', 'totalout', 'totalquanity', 'totalamount', 'disabled'
        ));
    }

    /** The "Net Making Cost / Sold" loop of salesfixing2.php (all branches). */
    private function makingTotals(string $fromdate, string $todate): array
    {
        $items = DB::select(
            'SELECT t1.* FROM tbl_invoice_details t1 JOIN tbl_invoice t2 ON t1.invoice_id = t2.id WHERE t2.date BETWEEN ? AND ? AND t1.item_details_id != 0',
            [$fromdate, $todate]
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
