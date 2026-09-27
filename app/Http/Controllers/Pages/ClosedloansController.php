<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of closedloans.php — "Closed Loans" report. */
class ClosedloansController extends PageController
{
    public function index(Request $request)
    {
        $rows = [];
        $totalinterestamount = 0;

        foreach (DB::table('tbl_loan')->where('status', 1)->get() as $rowloan) {
            $tamount = (float) DB::table('tbl_loan_repayment')->where('loan_id', $rowloan->id)->sum('amount');

            $interestamount = $tamount - (float) $rowloan->amount;
            $totalinterestamount += $interestamount;

            $rows[] = [
                'loan' => $rowloan,
                'tamount' => $tamount,
                'interestamount' => $interestamount,
                'status' => '<span class="badge badge-success">Closed</span>',
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.closedloans', compact('rows', 'totalinterestamount', 'currencyabb'));
    }
}
