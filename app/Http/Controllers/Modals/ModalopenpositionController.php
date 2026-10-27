<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveopenposition) in modals/modalopenposition.php */
class ModalopenpositionController extends Controller
{
    public function store(Request $request)
    {
        DB::table('tbl_position')->insert([
            'date' => todbdate($request->input('dateopenposition'), '1970-01-01'),
            'type' => (int) $request->input('typeopenposition'),
            'party' => (int) $request->input('partyopenposition'),
            'reference' => (string) $request->input('referenceopenposition', ''),
            'metalozrate' => (float) $request->input('metalozrateopenposition', 0),
            'quantity' => (float) $request->input('quantityopenposition', 0),
            'total' => (float) $request->input('totalopenposition', 0),
            'metal_type_id' => Metal::normalise($request->input('metalopenposition')),
        ]);

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
