<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddfield) in modals/modaladdfield.php */
class ModaladdfieldController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveaddfield')) {
            return back();
        }

        try {
            DB::table('tbl_field')->insert([
                'name' => (string) $request->input('nameaddfield'),
                'category' => (int) $request->input('categoryaddfield'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Field ');
        }

        return back();
    }
}
