<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewtransfersmt.php — "View Transfers" (metal transfers between branches).
 *
 * Added with the metal types, for a branch that trades more than one metal: a Metal column (the
 * transferred item's metal) and a Metal filter (?metal=<metal type id>, the metals the branch trades).
 */
class ViewtransfersmtController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranchfortbltm = Legacy::sessionBranchForTblTm();

        $query = branch_scope(DB::table('tbl_transfer_metal'), 'from_branch', $sessionbranchfortbltm);

        // ?metal=<id>: the transfers of that metal's items (App\Support\MetalDocumentSplit)
        $sessionbranch = Legacy::sessionBranch();
        $metals = Metal::options($sessionbranch);
        $showmetals = MetalDocumentSplit::shown($sessionbranch);
        $metal = $showmetals ? MetalDocumentSplit::pick($request->query('metal'), $sessionbranch) : null;
        Metal::whereItemMetal($query, $metal);

        $transfers = $query->get();
        $allmetals = Metal::options();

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
                'metal' => Metal::label($rowitem->metal_type_id ?? null, $allmetals),
                'from' => $rowfrom,
                'to' => $rowto,
                'barcode' => $barcode,
                'disabled' => $disabled,
            ];
        }

        return view('pages.viewtransfersmt', compact('rows', 'metals', 'metal', 'showmetals'));
    }
}
