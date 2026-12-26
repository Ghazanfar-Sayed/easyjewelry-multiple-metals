<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of accountbalances.php — balance of every account of the visible branch(es). */
class AccountbalancesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $id = $request->query('id'); // read by the legacy page but never used

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $accounts = branch_scope(DB::table('tbl_account'), 'branch', $sessionbranch)->get();

        $rows = [];
        $totalbalance = 0;
        $type = ''; // legacy: carried over from the previous iteration for unknown types

        foreach ($accounts as $rowaccount) {
            if ((int) $rowaccount->type == 1) {
                $type = 'Bank';
                $validatecolname = 'bank_account';
            } elseif ((int) $rowaccount->type === Account::CASH) {
                $type = 'Cash';
                $validatecolname = 'bank_account';
            } elseif ((int) $rowaccount->type == 2) {
                $type = 'Expense';
                $validatecolname = 'expense_account';
            } elseif ((int) $rowaccount->type == 3) {
                $type = 'Sales Income';
            } elseif ((int) $rowaccount->type == 4) {
                $type = 'Other Income';
            } elseif ((int) $rowaccount->type == 5) {
                $type = 'Liability';
            } elseif ((int) $rowaccount->type == 6) {
                $type = 'Current Asset';
            } elseif ((int) $rowaccount->type == 7) {
                $type = 'Fix/Deposit Asset';
            } elseif ((int) $rowaccount->type == 8) {
                $type = 'Long Term Liability';
            } elseif ((int) $rowaccount->type == 9) {
                $type = 'Loan';
            } elseif ((int) $rowaccount->type == 10) {
                continue; // Opening Balance Equities are skipped
            } elseif ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $type = accounttypename($rowaccount->type);
            }

            $balance = fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1];

            // capital prints as capital, and the total of what the company has and owes leaves it out
            if ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $balance = Account::capital((float) $balance);
            } else {
                $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));
                // Premium & Discount prints sell − buy (the total above keeps the ledger's sign)
                $balance = Account::shownBalance($rowaccount, (float) $balance);
            }

            $rows[] = [
                'row' => $rowaccount,
                'type' => $type,
                'issub' => (int) $rowaccount->type != (int) $rowaccount->parentcategory,
                'subname' => (int) $rowaccount->type != (int) $rowaccount->parentcategory ? fetchsubaccountname($rowaccount->parentcategory) : '',
                'branchname' => fetchbranchname($rowaccount->branch),
                'currencyabb' => fetchcurrencyabb($rowaccount->currency),
                'balance' => $balance,
            ];
        }

        $basecurrencyabb = fetchcurrencyabb(1);

        return view('pages.accountbalances', compact('rows', 'totalbalance', 'getfromdate', 'gettodate', 'amount_accuracy', 'basecurrencyabb', 'id'));
    }
}
