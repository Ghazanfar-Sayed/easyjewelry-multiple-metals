<?php

namespace App\Http\Controllers\Pages;

use App\Support\BillStones;
use App\Support\Legacy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewbillwholesale.php — read-only view of a wholesale "Metal Purchases" bill. */
class ViewbillwholesaleController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $id = (int) $request->query('id');

        $roweditbill = DB::table('tbl_bill')->where('id', $id)->first();

        if (! $roweditbill) {
            throw new HttpResponseException(redirect('/'));
        }

        $branch = $roweditbill->branch;

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 11;

        $editbilldetails = [];
        foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $roweditbilldetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditbilldetails->item_id)->first();

            $rownotavailable = DB::table('tbl_item_barcode')
                ->where('in_type', 1)
                ->where('in_ref_details_id', $roweditbilldetails->id)
                ->where(function ($q) {
                    $q->where('layaway', 1)->orWhere('available', 1)->orWhere('soldtoshopify', 1);
                })
                ->selectRaw('count(id) as tid')
                ->first();

            $editbilldetails[] = [
                'row' => $roweditbilldetails,
                'item' => $rowitembarcodeable,
                'tid' => (int) ($rownotavailable->tid ?? 0),
            ];
        }

        $editpaymentdetails = DB::table('tbl_transaction_currency')->where('billidpaid', $id)->get();

        return view('pages.viewbillwholesale', compact(
            'sessionbranch', 'id', 'roweditbill', 'branch', 'entersubdetailstype', 'editbilldetails', 'editpaymentdetails'
        ) + ['pagebranch' => $branch, 'piecestones' => BillStones::pieceStonesOf((int) $id)]);
    }
}
