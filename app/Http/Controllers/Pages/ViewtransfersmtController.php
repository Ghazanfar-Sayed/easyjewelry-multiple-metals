<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewtransfersmt.php — "View Transfers" (metal transfers between branches). */
class ViewtransfersmtController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranchfortbltm = Legacy::sessionBranchForTblTm();

        $transfers = branch_scope(DB::table('tbl_transfer_metal'), 'from_branch', $sessionbranchfortbltm)->get();

        $rows = [];
        // Legacy left $disabled / $barcode from the previous iteration when type was neither 1 nor 2.
        $disabled = '';
        $barcode = '';

        foreach ($transfers as $rowtransfer) {
            if ((int) $rowtransfer->type == 1) {
                $rowdisabledelete = DB::table('tbl_item_barcode')
                    ->where('available', 1)
                    ->where('in_type', 5)
                    ->where('in_ref_id', $rowtransfer->id)
                    ->selectRaw('count(id) as tquantity')
                    ->first();

                $disabled = '';

                if ((int) ($rowdisabledelete->tquantity ?? 0) > 0) {
                    $disabled = 'disabled';
                }

                $rowsubdetail = DB::table('tbl_item_barcode')->where('id', (int) $rowtransfer->item_details_id)->first();

                $barcode = $rowsubdetail->barcode ?? '';
            } elseif ((int) $rowtransfer->type == 2) {
                $disabled = '';
                $barcode = '-';
            }

            $rowitem = DB::table('tbl_item')->where('id', (int) $rowtransfer->item_id)->first();
            $rowfrom = DB::table('tbl_branch')->where('id', (int) $rowtransfer->from_branch)->first();
            $rowto = DB::table('tbl_branch')->where('id', (int) $rowtransfer->to_branch)->first();

            $rows[] = [
                'row' => $rowtransfer,
                'item' => $rowitem,
                'from' => $rowfrom,
                'to' => $rowto,
                'barcode' => $barcode,
                'disabled' => $disabled,
            ];
        }

        return view('pages.viewtransfersmt', compact('rows'));
    }
}
