<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (enterloanrepayment) in modals/modalenterloanrepayment.php.
 * The legacy modal read $_GET['id'] of the page it was included on (viewloanrepayments.php?id=);
 * the Blade form carries that query string on its action, so it is read from $request->query().
 */
class ModalenterloanrepaymentController extends Controller
{
    public function store(Request $request)
    {
        $id = $request->query('id', '');

        try {
            DB::table('tbl_loan_repayment')->insert([
                'date' => todbdate($request->input('loanrepaymentdate'), '1970-01-01'),
                'loan_id' => $id,
                'type' => (int) $request->input('loanrepaymenttype'),
                'method' => (int) $request->input('loanrepaymentmethod'),
                'bank' => (int) $request->input('loanrepaymentbank'),
                'amount' => (float) $request->input('loanrepaymentamount', 0),
                'creator' => Legacy::userId(),
            ]);
        } catch (QueryException $e) {
            // legacy: print_r($insert->errorInfo());
            return swal_redirect('Please try again !', $e->getMessage());
        }

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
