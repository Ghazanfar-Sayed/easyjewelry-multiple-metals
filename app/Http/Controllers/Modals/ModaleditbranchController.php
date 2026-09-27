<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditbranch) in modals/modaleditbranch.php */
class ModaleditbranchController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_branch')
                ->where('id', (int) $request->input('editbranchid'))
                ->update([
                    'name' => (string) $request->input('nameeditbranch'),
                    'email' => (string) $request->input('emaileditbranch'),
                    'landline_number' => (string) $request->input('landlinenumbereditbranch'),
                    'mobile_number' => (string) $request->input('mobilenumbereditbranch'),
                    'address' => (string) $request->input('addresseditbranch'),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Branch');
        }

        return back();
    }
}
