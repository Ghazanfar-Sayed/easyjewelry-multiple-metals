<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savecloseposition) in modals/modalcloseposition.php */
class ModalclosepositionController extends Controller
{
    public function store(Request $request)
    {
        DB::table('tbl_closed_position')->insert([
            'positionid' => (int) $request->input('positionidcloseposition'),
            'date' => todbdate($request->input('datecloseposition'), '1970-01-01'),
            'reference' => (string) $request->input('referencecloseposition', ''),
            'metalozrate' => (float) $request->input('metalozratecloseposition', 0),
            'quantity' => (float) $request->input('quantitycloseposition', 0),
        ]);

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
