<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveaddpartytype) of modals/modaladdpartytype (new, no legacy file; App\Models\PartyType). */
class ModaladdpartytypeController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameaddpartytype'));

        if (! $request->has('saveaddpartytype') || $name === '') {
            return back();
        }

        try {
            DB::table('tbl_party_type')->insert([
                'name' => mb_substr($name, 0, 100),
                'is_partner' => $request->boolean('ispartneraddpartytype') ? 1 : 0,
                'no_trn' => $request->boolean('notrnaddpartytype') ? 1 : 0,
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party Type ');
        }

        return back();
    }
}
