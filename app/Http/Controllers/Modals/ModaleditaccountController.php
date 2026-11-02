<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Account;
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

        $typeeditaccount = (string) $request->input('typeeditaccount');
        $current = DB::table('tbl_account')->where('id', $id)->first();
        $currenttype = $current && (int) $current->type !== (int) $current->parentcategory ? Account::subAccountType($current->parentcategory) : null;

        // an account under a sub account stays there, with the sub account's type
        if ($currenttype !== null) {
            $type = $currenttype;
            $parentcategory = $current->parentcategory;
        // "type-subaccountid" selects a sub account, a plain number a main category.
        } elseif (substr_count($typeeditaccount, '-') > 0) {
            $parentcategory = explode('-', $typeeditaccount)[1];
            $type = Account::subAccountType($parentcategory) ?? explode('-', $typeeditaccount)[0];
        } else {
            $type = $typeeditaccount;
            $parentcategory = $typeeditaccount;
        }

        if ((int) $type === Account::SHAREHOLDERS) {
            return swal_redirect('Please try again !', 'Select another type');
        }

        try {
            DB::table('tbl_account')
                ->where('id', (int) $request->input('editaccountid'))
                ->update([
                    'name' => (string) $request->input('nameeditaccount'),
                    'type' => $type,
                    'description' => (string) $request->input('descriptioneditaccount'),
                    'currency' => (string) $request->input('currencyeditaccount'),
                    'branch' => (string) $request->input('brancheditaccount'),
                    'parentcategory' => $parentcategory,
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Account ');
        }

        return back();
    }
}
