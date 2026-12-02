<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\ReturnMetal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewpurchasereturn.php — read-only view of a "Metal Purchase Return". */
class ViewpurchasereturnController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditpurchasereturn = DB::table('tbl_purchase_return')->where('id', $id)->first();

        $branch = (int) ($roweditpurchasereturn->branch ?? 0);

        validatepermission($sessionbranch, $branch);

        $details = [];
        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $roweditpurchasereturndetails) {
            $details[] = [
                'row' => $roweditpurchasereturndetails,
                'item' => DB::table('tbl_item')->where('id', $roweditpurchasereturndetails->item_id)->first(),
            ];
        }

        return view('pages.viewpurchasereturn', [
            'id' => $id,
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'roweditpurchasereturn' => $roweditpurchasereturn,
            'details' => $details,
            'availableitems' => $this->getavailableitemseditpurchasereturn($id),
            // App\Support\ReturnMetal: $purchasereturnmetal (null = Mixed) / $purchasereturnmetallabel / $purchasereturnmetaloptions / $purchasereturnmetalrate
        ] + ReturnMetal::storedVars(ReturnMetal::PURCHASE, $roweditpurchasereturn));
    }

    /** Legacy getavailableitemseditpurchasereturn($pdo,$id). */
    private function getavailableitemseditpurchasereturn(int $id): string
    {
        $output = '';

        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $roweditpurchasereturndetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditpurchasereturndetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        foreach (DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)->get() as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
