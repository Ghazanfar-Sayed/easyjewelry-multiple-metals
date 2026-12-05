<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Support\AccountCodes;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditaccount) in modals/modaleditaccount.php */
class ModaleditaccountController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editaccountid');

        // a Shareholders account keeps its type, currency and branch
        if ((int) DB::table('tbl_account')->where('id', $id)->value('type') === Account::SHAREHOLDERS) {
            try {
                DB::table('tbl_account')->where('id', $id)->update([
                    'name' => (string) $request->input('nameeditaccount'),
                    'description' => (string) $request->input('descriptioneditaccount'),
                ]);
            } catch (QueryException) {
                return swal_redirect('Please try again !', 'Duplicate Account ');
            }

            return back();
        }

        $typeeditaccount = trim((string) $request->input('typeeditaccount'));
        $current = DB::table('tbl_account')->where('id', $id)->first();
        if (! $current) {
            return back();
        }

        // QuickBooks: the account type never changes; the detail type may, to another detail type of
        // the same type ("type-subaccountid") or to none (the plain type). A type the select does not
        // offer (Sales Income) posts nothing: the account keeps what it has.
        $type = (int) $current->type;
        if ($typeeditaccount === '') {
            $parentcategory = (int) $current->parentcategory;
        } elseif (substr_count($typeeditaccount, '-') > 0) {
            $parentcategory = (int) explode('-', $typeeditaccount)[1];
            if ($error = Account::detailTypeError($type, $parentcategory, $current->parentcategory)) {
                return swal_redirect('Please try again !', $error);
            }
        } elseif ((int) $typeeditaccount === $type) {
            $parentcategory = $type;
        } else {
            return swal_redirect('Please try again !', 'An account keeps its type ('.accounttypename($type).'): choose one of its detail types or none');
        }

        if ((int) $type === Account::SHAREHOLDERS) {
            return swal_redirect('Please try again !', 'Select another type');
        }

        // QuickBooks "Is sub-account": a form without the field keeps the parent the account has
        $parent = $request->has('parenteditaccount') || $request->has('issubeditaccount')
            ? ($request->boolean('issubeditaccount') ? (int) $request->input('parenteditaccount') : 0)
            : (int) ($current->parent_account ?? 0);
        if ($request->boolean('issubeditaccount') && $parent === 0) {
            return swal_redirect('Please try again !', 'Select the parent account');
        }
        if ($error = Account::parentError($parent, (int) $type, (int) $request->input('brancheditaccount'), $id)) {
            return swal_redirect('Please try again !', $error);
        }

        // FTA plan R1.4: the optional QuickBooks account number; a form without the field keeps it
        $code = $request->has('codeeditaccount') ? AccountCodes::normalize($request->input('codeeditaccount')) : AccountCodes::normalize($current->code ?? null);
        if ($error = AccountCodes::error($code, $id)) {
            return swal_redirect('Please try again !', $error);
        }

        try {
            DB::table('tbl_account')
                ->where('id', (int) $request->input('editaccountid'))
                ->update([
                    'name' => (string) $request->input('nameeditaccount'),
                    'code' => $code,
                    'type' => $type,
                    'description' => (string) $request->input('descriptioneditaccount'),
                    'currency' => (string) $request->input('currencyeditaccount'),
                    'branch' => (string) $request->input('brancheditaccount'),
                    'parentcategory' => $parentcategory,
                    'parent_account' => $parent,
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Account ');
        }

        return back();
    }
}
