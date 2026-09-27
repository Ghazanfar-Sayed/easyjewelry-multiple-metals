<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditlocation) in modals/modaleditlocation.php */
class ModaleditlocationController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveeditlocation')) {
            return back();
        }

        try {
            DB::table('tbl_location')->where('id', (int) $request->input('editlocationid'))->update([
                'code' => (string) $request->input('codeeditlocation'),
                'description' => (string) $request->input('descriptioneditlocation'),
                'weight' => (float) $request->input('weighteditlocation', 0),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Location');
        }

        return back();
    }
}
