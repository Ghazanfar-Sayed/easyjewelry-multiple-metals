<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (checklocation) in modals/modalchecklocation.php.
 * The legacy modal took the location from $_GET['id'] of the page it was shown on
 * (viewchecksbylocation.php?id=N); the form action keeps that ?id= query string.
 */
class ModalchecklocationController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('checklocation')) {
            return back();
        }

        $location_id = $request->query('id', '');

        DB::table('tbl_location_check')->insert([
            'date' => date('Y-m-d H:i:s'),
            'remarks' => (string) $request->input('remarkschecklocation', ''),
            'location_id' => $location_id === '' ? 0 : (int) $location_id,
            'creator' => Legacy::userId(),
        ]);

        return back();
    }
}
