<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddparty) in modals/modaladdparty.php */
class ModaladdpartyController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_party')->insert([
                'party_name' => (string) $request->input('partynameaddparty'),
                'type' => (string) $request->input('typeaddparty'),
                'description' => (string) $request->input('descriptionaddparty'),
                'contact_number' => (string) $request->input('contact_numberaddparty'),
                'email' => (string) $request->input('emailaddparty'),
                'trn' => (string) $request->input('trnaddparty'),
                'currency' => (string) $request->input('currencyaddparty'),
                'branch' => (string) $request->input('branchaddparty'),
                'placeofbirth' => (string) $request->input('placeofbirthaddparty'),
                'birthday' => (string) $request->input('birthdayaddparty'),
                'pid' => (string) $request->input('pidaddparty'),
                'nationality' => (string) $request->input('nationalityaddparty'),
                'resedentialstatus' => (string) $request->input('resedentialstatusaddparty'),
                'address' => (string) $request->input('addressaddparty'),
                'sourceoffund' => (string) $request->input('sourceoffundaddparty'),
                'politicalconnection' => (string) $request->input('politicalconnectionaddparty'),
                'employmentstatus' => (string) $request->input('employmentstatushaddparty'),
                'employmentdetails' => (string) $request->input('employmentdetailsaddparty'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
