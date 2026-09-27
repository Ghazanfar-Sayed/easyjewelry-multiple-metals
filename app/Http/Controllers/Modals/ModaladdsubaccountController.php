<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddsubaccount) in modals/modaladdsubaccount.php */
class ModaladdsubaccountController extends Controller
{
    public function store(Request $request)
    {
        try {
            DB::table('tbl_subaccount')->insert([
                'name' => (string) $request->input('nameaddsubaccount'),
                'type' => (string) $request->input('typeaddsubaccount'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Sub Account');
        }

        return back();
    }
}
