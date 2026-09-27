<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditparty) in modals/modaleditparty.php */
class ModaleditpartyController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_party')
                ->where('id', (int) $request->input('editpartyid'))
                ->update([
                    'party_name' => (string) $request->input('partynameeditparty'),
                    'type' => (string) $request->input('typeeditparty'),
                    'description' => (string) $request->input('descriptioneditparty'),
                    'contact_number' => (string) $request->input('contact_numbereditparty'),
                    'email' => (string) $request->input('emaileditparty'),
                    'trn' => (string) $request->input('trneditparty'),
                    'currency' => (string) $request->input('currencyeditparty'),
                    'branch' => (string) $request->input('brancheditparty'),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
