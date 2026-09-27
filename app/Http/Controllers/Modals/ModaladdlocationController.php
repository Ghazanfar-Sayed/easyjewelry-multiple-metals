<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddlocation) in modals/modaladdlocation.php */
class ModaladdlocationController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveaddlocation')) {
            return back();
        }

        try {
            DB::table('tbl_location')->insert([
                'code' => (string) $request->input('codeaddlocation'),
                'description' => (string) $request->input('descriptionaddlocation'),
                'weight' => (float) $request->input('weightaddlocation', 0),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Location');
        }

        return back();
    }
}
