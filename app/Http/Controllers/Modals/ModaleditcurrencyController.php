<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveeditcurrency) in modals/modaleditcurrency.php */
class ModaleditcurrencyController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_currency')
                ->where('id', (int) $request->input('editcurrencyid'))
                ->update([
                    'currency_abbreviation' => (string) $request->input('currencyabbedit'),
                    'exchange_rate' => (string) $request->input('exchangerateedit'),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Currency');
        }

        return back();
    }
}
