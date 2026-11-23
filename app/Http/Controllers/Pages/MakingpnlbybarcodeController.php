<?php

namespace App\Http\Controllers\Pages;

use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of makingpnlbybarcode.php — making-charge profit/loss per sold barcode. */
class MakingpnlbybarcodeController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        // by the date and time of the sale
        $items = chronological_order(VoidedDocument::notVoided(DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id'), 't2')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0)
            ->select('t1.*', 't2.date as invoice_date', 't2.created_at as invoice_created_at'), 't2.')
            ->orderBy('t1.id')
            ->get();

        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        $totalout = 0;
        $totalin = 0;

        $rows = [];

        // every sold barcode in one query per 1,000 (was one query per invoice line)
        $barcodes = [];
        foreach ($items->pluck('item_details_id')->unique()->chunk(1000) as $chunk) {
            $found = DB::table('tbl_item_barcode')
                ->select('id', 'item_id', 'barcode', 'in_type', 'in_ref_id', 'out_ref_id', 'gweight', 'pweight', 'unitmaking')
                ->whereIn('id', $chunk->all())
                ->get();
            foreach ($found as $rowbarcode) {
                $barcodes[(int) $rowbarcode->id] = $rowbarcode;
            }
        }

        foreach ($items as $rowitem) {
            $rowbarcode = $barcodes[(int) $rowitem->item_details_id] ?? null;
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
            $pweight = (float) $rowbarcode->pweight;
            $gweight = (float) $rowbarcode->gweight;

            $cost = (float) $rowbarcode->unitmaking * $gweight;
            $price = (float) $rowitem->totalmaking;
            $pnl = $price - $cost;

            $totalqty = $totalqty + $qty;
            $totalpweight = $totalpweight + $pweight;
            $totalgweight = $totalgweight + $gweight;
            $totalamount = $totalamount + $pnl;

            $totalout = $totalout + $price;
            $totalin = $totalin + $cost;

            $rows[] = [
                'barcode' => $rowbarcode,
                'item' => $rowitem,
                'name' => $name,
                'inhreflink' => $inhreflink,
                'qty' => $qty,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'cost' => $cost,
                'price' => $price,
                'pnl' => $pnl,
            ];
        }

        return view('pages.makingpnlbybarcode', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'rows',
            'totalqty', 'totalpweight', 'totalgweight', 'totalamount', 'totalout', 'totalin'
        ));
    }
}
