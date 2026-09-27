<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewloanrepayments.php — repayments of one loan (?id=). */
class ViewloanrepaymentsController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id', 0);

        $rowloan = DB::table('tbl_loan')->where('id', $id)->first();
        if (! $rowloan) {
            abort(404);
        }

        $disabled = '';
        if ((int) $rowloan->status == 1) {
            $disabled = 'disabled';
        }

        $payments = DB::table('tbl_loan_repayment')->where('loan_id', $rowloan->id)->orderBy('date', 'asc')->get();

        $partyname = fetchpartyname($rowloan->party);
        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewloanrepayments', compact('id', 'rowloan', 'disabled', 'payments', 'partyname', 'currencyabb'));
    }
}
