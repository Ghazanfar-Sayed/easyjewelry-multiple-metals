<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Services\CorporateTaxService;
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

            $disabled = '';

            if (DB::table('tbl_expense')
                ->where('expense_account', $rowaccount->id)
                ->orWhere('bank_account', $rowaccount->id)
                ->exists()) {
                $disabled = 'disabled';
            }

            if (DB::table('tbl_bank_transfer')
                ->where('from_bank_account', $rowaccount->id)
                ->orWhere('to_bank_account', $rowaccount->id)
                ->exists()) {
                $disabled = 'disabled';
            }

            // the total of the partner parties: it can be edited but not deleted
            if ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $disabled = 'disabled';
            }

            // debited or credited by a Corporate Tax provision journal
            if (CorporateTaxService::lockedAccount($rowaccount->id) !== null) {
                $disabled = 'disabled';
            }

            $rows[] = [
                'account' => $rowaccount,
                'type' => $type,
                'disabled' => $disabled,
            ];
        }

        return view('pages.viewaccounts', compact('rows'));
    }
}
