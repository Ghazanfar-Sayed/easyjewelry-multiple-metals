<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveaddparty) in modals/modaladdparty.php. The branch is a
 * multi-select (branchaddparty[], 0 = All Branches), see App\Models\Party.
 */
class ModaladdpartyController extends Controller
{
    public function store(Request $request)
    {
        $branches = Party::chosenBranches($request->input('branchaddparty', []));
        if ($branches === []) {
            return swal_redirect('Please try again !', 'Select a branch');
        }

        $contactNumber = (string) $request->input('contact_numberaddparty');
        if (Party::duplicateExists($contactNumber, (string) $request->input('currencyaddparty'), $branches)) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        try {
            DB::transaction(function () use ($request, $branches, $contactNumber) {
                $id = DB::table('tbl_party')->insertGetId([
                    'party_name' => (string) $request->input('partynameaddparty'),
                    'type' => (string) $request->input('typeaddparty'),
                    'description' => (string) $request->input('descriptionaddparty'),
                    'contact_number' => $contactNumber,
                    'email' => (string) $request->input('emailaddparty'),
                    'trn' => (string) $request->input('trnaddparty'),
                    'currency' => (string) $request->input('currencyaddparty'),
                    'branch' => Party::primaryBranch($branches),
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
                Party::saveOtherBranches($id, $branches);
            });
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
