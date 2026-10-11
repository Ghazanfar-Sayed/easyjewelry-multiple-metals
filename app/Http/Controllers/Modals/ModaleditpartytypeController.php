<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\PartyType;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST handler (saveeditpartytype) of modals/modaleditpartytype (new, no legacy file): renames a
 * party type and sets its flags — a built-in type keeps its flags (App\Models\PartyType).
 */
class ModaleditpartytypeController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editpartytypeid');
        $name = trim((string) $request->input('nameeditpartytype'));

        if (! $request->has('saveeditpartytype') || $name === '' || $id <= 0) {
            return back();
        }

        $columns = ['name' => mb_substr($name, 0, 100)];
        if (! in_array($id, PartyType::BUILT_IN, true)) {
            $columns['is_partner'] = $request->boolean('ispartnereditpartytype') ? 1 : 0;
            $columns['no_trn'] = $request->boolean('notrneditpartytype') ? 1 : 0;
        }

        try {
            DB::table('tbl_party_type')->where('id', $id)->update($columns);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party Type ');
        }

        return back();
    }
}
