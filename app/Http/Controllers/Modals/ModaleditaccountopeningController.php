<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditaccountopening) in modals/modaleditaccountopening.php */
class ModaleditaccountopeningController extends Controller
{
    public function store(Request $request)
    {
        DB::table('tbl_account')
            ->where('id', (int) $request->input('editaccountopeningid'))
            ->update([
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => Legacy::userId(),
                'currency_opening_balance' => (string) $request->input('currencyopeningbalance_ao'),
                'currency' => (string) $request->input('currencyaccountopening_ao'),
            ]);

        return back();
    }
}
