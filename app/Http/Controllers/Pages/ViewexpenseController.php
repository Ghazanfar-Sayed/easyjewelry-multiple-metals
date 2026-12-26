<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewexpense.php — read-only "View Cheque" (tbl_expense_main + tbl_expense lines). */
class ViewexpenseController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditexpense = DB::table('tbl_expense_main')->where('id', $id)->first();
        $currency = $roweditexpense->currency ?? null;

        $expensedetails = DB::table('tbl_expense')->where('expense_id', $id)->get();

        // the party named on a cheque that an account pays (App\Support\ChequePayment)
        $namedParty = (int) ($roweditexpense->expense_account ?? 0) > 0 ? (int) $roweditexpense->party : 0;

        // Legacy never defined $branch on this page (all branches).
        $branch = null;

        return view('pages.viewexpense', compact('id', 'roweditexpense', 'currency', 'expensedetails', 'branch', 'namedParty'));
    }
}
