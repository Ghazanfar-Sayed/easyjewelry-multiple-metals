<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of billremovedpart.php — a stand-alone fragment (the "removed" pages of bill.php: tax bill,
 * hedge voucher and metal-amount purchase bill). It has no PHP header of its own and relies on the
 * variables bill.php defines ($rowbill, $rowparty, $rowbranch, $fmt, $duedatecalc, $typeuf, ...),
 * so it reuses BillController's context (same ?id= and ?type= parameters and permission checks).
 */
class BillremovedpartController extends BillController
{
    public function index(Request $request)
    {
        $vars = $this->billContext($request);

        // second page re-queries the details (purchase return or bill), third page always the bill details
        if ($vars['type'] == 2) {
            $vars['invoicedetails'] = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $vars['id'])->get();
        } else {
            $vars['invoicedetails'] = DB::table('tbl_bill_details')->where('bill_id', $vars['id'])->get();
        }
        $vars['invoicedetails3'] = DB::table('tbl_bill_details')->where('bill_id', $vars['id'])->get();

        return view('pages.billremovedpart', $vars);
    }
}
