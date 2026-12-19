<?php

namespace App\Http\Controllers\Pages;

use App\Support\BillStones;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewbill.php — read-only view of a purchase bill (same form as editbill.php, no POST handler). */
class ViewbillController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = $request->query('id');

        $roweditbill = DB::table('tbl_bill')->where('id', $id)->first();
        if (! $roweditbill) {
            abort(404);
        }

        $branch = $roweditbill->branch;
        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 11;

        $editbilldetails = [];
        foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $roweditbilldetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditbilldetails->item_id)->first();
            $editbilldetails[] = ['row' => $roweditbilldetails, 'item' => $rowitembarcodeable];
        }

        $editpaymentdetails = DB::table('tbl_transaction_currency')->where('billidpaid', $id)->get();

        // 'branch' is clobbered by the global view composer (Legacy::vars()), so the bill branch travels as $pagebranch too
        return view('pages.viewbill', compact('sessionbranch', 'id', 'roweditbill', 'branch', 'entersubdetailstype', 'editbilldetails', 'editpaymentdetails') + ['pagebranch' => $branch, 'piecestones' => BillStones::pieceStonesOf((int) $id)] + EditbillController::billMetalVars($roweditbill));
    }
}
