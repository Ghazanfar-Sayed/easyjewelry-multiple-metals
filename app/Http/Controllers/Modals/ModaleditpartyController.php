<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveeditparty) in modals/modaleditparty.php. The branch (read-only in
 * the legacy modal) can be changed while the party has no records in it (Party::branchLocked()),
 * by users who see every branch.
 */
class ModaleditpartyController extends Controller
{
    public function store(Request $request)
    {
        $party = DB::table('tbl_party')->where('id', (int) $request->input('editpartyid'))->first();
        if (! $party) {
            return back();
        }

        $branch = (int) $request->input('brancheditparty');
        if ($branch !== (int) $party->branch) {
            if (! Party::canChooseBranches() || ! DB::table('tbl_branch')->where('id', $branch)->exists()) {
                $branch = (int) $party->branch;
            } elseif (Party::branchLocked($party)) {
                return swal_redirect('Please try again !', 'The party has records in '.fetchbranchname($party->branch).', so it must stay in that branch.');
            }
        }

        try {
            DB::table('tbl_party')
                ->where('id', $party->id)
                ->update([
                    'party_name' => (string) $request->input('partynameeditparty'),
                    'type' => (string) $request->input('typeeditparty'),
                    'description' => (string) $request->input('descriptioneditparty'),
                    'contact_number' => (string) $request->input('contact_numbereditparty'),
                    'email' => (string) $request->input('emaileditparty'),
                    'trn' => (string) $request->input('trneditparty'),
                    'currency' => (string) $request->input('currencyeditparty'),
                    'branch' => $branch,
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
