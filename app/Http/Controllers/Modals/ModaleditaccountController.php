<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditaccount) in modals/modaleditaccount.php */
class ModaleditaccountController extends Controller
{
    public function store(Request $request)
    {
        $typeeditaccount = (string) $request->input('typeeditaccount');

        // "type-subaccountid" selects a sub account, a plain number a main category.
        if (substr_count($typeeditaccount, '-') > 0) {
            $type = explode('-', $typeeditaccount)[0];
            $parentcategory = explode('-', $typeeditaccount)[1];
        } else {
            $type = $typeeditaccount;
            $parentcategory = $typeeditaccount;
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
