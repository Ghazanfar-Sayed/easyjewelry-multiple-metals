<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewaccounts.php — "Accounts" list (type path, currency, branch). */
class ViewaccountsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $rows = [];

        foreach (branch_scope(DB::table('tbl_account'), 'branch', $sessionbranch)->get() as $rowaccount) {
            $type = '';
            $validatecolname = '';

            if ($rowaccount->type == 1) {
                $type = 'Bank';
                $validatecolname = 'bank_account';
            } elseif ($rowaccount->type == Account::CASH) {
                $type = 'Cash';
                $validatecolname = 'bank_account';
            } elseif ($rowaccount->type == 2) {
                $type = 'Expense';
                $validatecolname = 'expense_account';
            } elseif ($rowaccount->type == 3) {
                $type = 'Sales Income';
            } elseif ($rowaccount->type == 4) {
                $type = 'Other Income';
            } elseif ($rowaccount->type == 5) {
                $type = 'Liability';
            } elseif ($rowaccount->type == 6) {
                $type = 'Current Asset';
            } elseif ($rowaccount->type == 7) {
                $type = 'Fix/Deposit Asset';
            } elseif ($rowaccount->type == 8) {
                $type = 'Long Term Liability';
            } elseif ($rowaccount->type == 9) {
                $type = 'Loan';
            } elseif ($rowaccount->type == 10) {
                $type = 'Opening Balance Equities';
            } elseif ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $type = accounttypename($rowaccount->type);
            }

            if ($rowaccount->type != $rowaccount->parentcategory) {
                $type .= ' > '.fetchsubaccountname($rowaccount->parentcategory);
            }

            // the same rule as the panel and the server (Account::deleteRefusal()): Shareholders, a Corporate
            // Tax provision account and an account with transactions cannot be deleted
            $refusal = Account::deleteRefusal($rowaccount->id);
            $disabled = $refusal !== null ? 'disabled' : '';

            $rows[] = [
                'account' => $rowaccount,
                'type' => $type,
                'disabled' => $disabled,
                'refusal' => $refusal,
            ];
        }

        return view('pages.viewaccounts', compact('rows'));
    }
}
