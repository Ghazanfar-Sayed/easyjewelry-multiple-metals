<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewtransferbt.php — read-only view of a bank-to-bank transfer (no branch check: commented out in the legacy file). */
class ViewtransferbtController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditbanktransferbt = DB::table('tbl_bank_transfer')->where('id', $id)->first();
        abort_if($roweditbanktransferbt === null, 404);

        return view('pages.viewtransferbt', compact('id', 'roweditbanktransferbt'));
    }
}
