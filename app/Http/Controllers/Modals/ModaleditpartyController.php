<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveeditparty) in modals/modaleditparty.php. The branch (read-only in
 * the legacy modal) is a multi-select now (brancheditparty[], 0 = All Branches); a branch can be
 * taken off only while the party has no records there, see App\Models\Party.
 */
class ModaleditpartyController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editpartyid');

        $branches = Party::chosenBranches($request->input('brancheditparty', []), $id);
        if ($branches === []) {
            return swal_redirect('Please try again !', 'Select a branch');
        }

        if ($locked = Party::lockedBranchesRemoved($id, $branches)) {
            return swal_redirect('Please try again !', 'The party has records in '.Party::namesOf($locked).', so it must stay in that branch.');
        }

        $contactNumber = (string) $request->input('contact_numbereditparty');
        if (Party::duplicateExists($contactNumber, (string) $request->input('currencyeditparty'), $branches, $id)) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        try {
            DB::transaction(function () use ($request, $id, $branches, $contactNumber) {
                DB::table('tbl_party')
                    ->where('id', $id)
                    ->update([
                        'party_name' => (string) $request->input('partynameeditparty'),
                        'type' => (string) $request->input('typeeditparty'),
                        'description' => (string) $request->input('descriptioneditparty'),
                        'contact_number' => $contactNumber,
                        'email' => (string) $request->input('emaileditparty'),
                        'trn' => (string) $request->input('trneditparty'),
                        'currency' => (string) $request->input('currencyeditparty'),
                        'branch' => Party::primaryBranch($branches),
                    ]);
                Party::saveOtherBranches($id, $branches);
            });
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
