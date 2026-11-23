<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Support\AccountCodes;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddaccount) in modals/modaladdaccount.php */
class ModaladdaccountController extends Controller
{
    public function store(Request $request)
    {
        $typeaddaccount = (string) $request->input('typeaddaccount');

        // "type-subaccountid" selects a sub account, a plain number a main category.
        // An account under a sub account always takes the sub account's type.
        if (substr_count($typeaddaccount, '-') > 0) {
            $parentcategory = explode('-', $typeaddaccount)[1];
            $type = Account::subAccountType($parentcategory) ?? explode('-', $typeaddaccount)[0];
        } else {
            $type = $typeaddaccount;
            $parentcategory = $typeaddaccount;
        }

        // every branch has its one Shareholders account already
        if ((int) $type === Account::SHAREHOLDERS) {
            return swal_redirect('Please try again !', 'Select another type');
        }

        // QuickBooks "Is sub-account": a parent of the same type and branch
        $parent = $request->boolean('issubaddaccount') ? (int) $request->input('parentaddaccount') : 0;
        if ($request->boolean('issubaddaccount') && $parent === 0) {
            return swal_redirect('Please try again !', 'Select the parent account');
        }
        if ($error = Account::parentError($parent, (int) $type, (int) $request->input('branchaddaccount'))) {
            return swal_redirect('Please try again !', $error);
        }

        // FTA plan R1.4: the optional QuickBooks account number, unique when set
        $code = AccountCodes::normalize($request->input('codeaddaccount'));
        if ($error = AccountCodes::error($code)) {
            return swal_redirect('Please try again !', $error);
        }

        try {
            DB::table('tbl_account')->insert([
                'name' => (string) $request->input('nameaddaccount'),
                'code' => $code,
                'type' => $type,
                'description' => (string) $request->input('descriptionaddaccount'),
                'currency' => (string) $request->input('currencyaddaccount'),
                'branch' => (string) $request->input('branchaddaccount'),
                'parentcategory' => $parentcategory,
                'parent_account' => $parent,
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Account ');
        }

        return back();
    }
}
