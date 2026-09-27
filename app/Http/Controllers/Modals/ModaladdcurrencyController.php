<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddcurrency) in modals/modaladdcurrency.php */
class ModaladdcurrencyController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_currency')->insert([
                'currency_abbreviation' => (string) $request->input('currencyabbreviation'),
                'exchange_rate' => (string) $request->input('exchangerate'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Currency');
        }

        return back();
    }
}
