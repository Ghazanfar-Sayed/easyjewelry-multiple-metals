<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Support\ClosingDate;
use App\Support\Emirates;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddbranch) in modals/modaladdbranch.php (+ the new closing date). */
class ModaladdbranchController extends Controller
{
    public function store(Request $request)
    {
        if (($error = ClosingDate::instance()->branchDateError(null, $request->input('closingdateaddbranch'), null)) !== null) {
            return swal_redirect('Please try again !', $error);
        }

        try {
            DB::table('tbl_branch')->insert([
                'name' => (string) $request->input('nameaddbranch'),
                'email' => (string) $request->input('emailaddbranch'),
                'landline_number' => (string) $request->input('landlinenumberaddbranch'),
                'mobile_number' => (string) $request->input('mobilenumberaddbranch'),
                'address' => (string) $request->input('addressaddbranch'),
                'emirate' => Emirates::normalize($request->input('emirateaddbranch')),
                'closing_date' => ClosingDate::monthDay($request->input('closingdateaddbranch')),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Branch');
        }

        // every branch has a default shareholder
        Party::ensureShareholders();

        return back();
    }
}
