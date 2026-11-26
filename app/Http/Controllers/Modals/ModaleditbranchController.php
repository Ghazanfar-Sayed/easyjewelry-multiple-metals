<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\ClosingDate;
use App\Support\Emirates;
use App\Support\Metal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditbranch) in modals/modaleditbranch.php (+ the new closing date and metal types). */
class ModaleditbranchController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editbranchid');

        // closing less (an earlier closing date) / clearing it needs the closing-date password
        if (($error = ClosingDate::instance()->branchDateError($id, $request->input('closingdateeditbranch'), $request->input('closingpasswordeditbranch'))) !== null) {
            return swal_redirect('Please try again !', $error);
        }

        $metals = Metal::fromInput($request->input('metaltypeseditbranch'));
        if ($metals === []) {
            return swal_redirect('Please try again !', 'Choose at least one metal type');
        }

        try {
            DB::table('tbl_branch')
                ->where('id', $id)
                ->update([
                    'name' => (string) $request->input('nameeditbranch'),
                    'email' => (string) $request->input('emaileditbranch'),
                    'landline_number' => (string) $request->input('landlinenumbereditbranch'),
                    'mobile_number' => (string) $request->input('mobilenumbereditbranch'),
                    'address' => (string) $request->input('addresseditbranch'),
                    'emirate' => Emirates::normalize($request->input('emirateeditbranch')),
                    'closing_date' => ClosingDate::monthDay($request->input('closingdateeditbranch')),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Branch');
        }

        Metal::syncBranch($id, $metals);

        return back();
    }
}
