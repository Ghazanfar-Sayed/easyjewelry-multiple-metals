<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of stockaging.php — age (days since inward document) of every available barcode. */
class StockagingController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('layaway', 0)
            ->where('available', 0)
            ->get();

        $rows = [];

        // Legacy left $tablename from the previous iteration when in_type matched none of the cases.
        $tablename = null;
        $name = null;

        foreach ($items as $rowitem) {
            if ($rowitem->in_type == 1) {
                $tablename = 'tbl_bill';
                $name = 'Metal Purchase';
            } elseif ($rowitem->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
                $name = 'Metal Exchange';
            } elseif ($rowitem->in_type == 4) {
                $tablename = 'tbl_opening';
                $name = 'Metal Opening';
            } elseif ($rowitem->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
                $name = 'Metal Transfer';
            }

            $rowbasedontype = null;
            if ($tablename !== null) {
                try {
                    $rowbasedontype = DB::table($tablename)->where('id', $rowitem->in_ref_id)->first();
                } catch (QueryException) {
                    $rowbasedontype = null;
                }
            }

            // new DateTime(null) in the legacy code meant "now" when the source row was missing.
            $earlier = new DateTime($rowbasedontype->date ?? 'now');
            $later = new DateTime;

            $abs_diff = $later->diff($earlier)->format('%a');

            $rowtitemcode = DB::table('tbl_item')->select('item_code')->where('id', $rowitem->item_id)->first();

            $rows[] = [
                'item' => $rowitem,
                'item_code' => $rowtitemcode->item_code ?? '',
                'abs_diff' => $abs_diff,
            ];
        }

        return view('pages.stockaging', compact('weight_accuracy', 'rows'));
    }
}
