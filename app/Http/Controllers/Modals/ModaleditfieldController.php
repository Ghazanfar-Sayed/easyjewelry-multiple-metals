<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditfield) in modals/modaleditfield.php */
class ModaleditfieldController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveeditfield')) {
            return back();
        }

        try {
            DB::table('tbl_field')->where('id', (int) $request->input('editfieldid'))->update([
                'name' => (string) $request->input('nameeditfield'),
                'category' => (int) $request->input('categoryeditfield'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Field ');
        }

        return back();
    }
}
