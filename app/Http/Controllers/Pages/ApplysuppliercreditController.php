<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\SupplierCreditException;
use App\Support\Legacy;
use App\Support\SupplierCredit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION (no legacy file): "Apply supplier credit" on the classic bill view pages
 * (viewbill / viewbillwholesale) — QuickBooks applies credits to open bills in Pay Bills. Settles
 * what a saved bill still owes from the supplier's credit (App\Support\SupplierCredit::applyToBill()).
 *
 * Guarded like an edit of the bill: the role needs editbill.php (EnsureAllowedUrl alias), the bill's
 * closed period asks for the closing-date password (ClosingDateRules 'applysuppliercredit') and a
 * view opened before the bill changed is refused (EditGuard, the token of the view page).
 */
class ApplysuppliercreditController extends PageController
{
    public function store(Request $request)
    {
        $id = (int) $request->input('id');
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        if (! $bill) {
            abort(404);
        }
        validatepermission(Legacy::sessionBranch(), $bill->branch);

        if (! $request->has('saveapplysuppliercredit')) {
            return back();
        }

        $amount = SupplierCredit::posted($request->input('suppliercreditamount'));
        if ($amount === null) {
            return swal_redirect(SupplierCreditException::TITLE, '"'.$request->input('suppliercreditamount').'" is not a number.');
        }

        try {
            SupplierCredit::applyToBill($id, $amount, Legacy::userId());
        } catch (SupplierCreditException $e) {
            return swal_redirect(SupplierCreditException::TITLE, $e->getMessage());
        }

        return swal_redirect(
            'Supplier credit applied',
            SupplierCredit::fmt($amount).' '.fetchcurrencyabb($bill->currency).' of credit from '.trim((string) fetchpartyname($bill->party)).' now settles Bill #'.$id.'.',
            'success',
        );
    }
}
