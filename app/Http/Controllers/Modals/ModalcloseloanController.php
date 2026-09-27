<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (closeloan) in modals/modalcloseloan.php */
class ModalcloseloanController extends Controller
{
    public function store(Request $request)
    {
        $one = 1;

        DB::table('tbl_loan')->where('id', (int) $request->input('closeloanid'))->update([
            'end_date' => todbdate($request->input('enddatecloseloan'), '1970-01-01'),
            'status' => $one,
        ]);

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
