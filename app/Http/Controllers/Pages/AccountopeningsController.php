<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Models\Party;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of accountopenings.php — account opening balances list. */
class AccountopeningsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_account'), 'branch', $sessionbranch)->get() as $rowaccount) {
            // a Shareholders account is a total: the openings are on its partner parties
            if ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                continue;
            }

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
                continue;
                // $type = "Opening Balance Equities"; (unreachable in legacy too)
            }

            if ($rowaccount->type != $rowaccount->parentcategory) {
                $type .= ' > '.fetchsubaccountname($rowaccount->parentcategory);
            }

            if ((int) $rowaccount->opening_editor == 0) {
                $opening_editor = '-';
                $opening_edit_date = '-';
                $currency_opening_balance = 0;
                // legacy also wrote $rowcurrencyaccountopening->currency_abbreviation = "" (unused, dropped)
            } else {
                $opening_editor = fetchusername($rowaccount->opening_editor);
                $opening_edit_date = date('d/M/Y', strtotime($rowaccount->opening_edit_date));
                $currency_opening_balance = $rowaccount->currency_opening_balance;
            }

            $rows[] = [
                'account' => $rowaccount,
                'type' => $type,
                'isparent' => $rowaccount->type == $rowaccount->parentcategory,
                'subaccountname' => $rowaccount->type == $rowaccount->parentcategory ? '' : fetchsubaccountname($rowaccount->parentcategory),
                'currencyabb' => fetchcurrencyabb($rowaccount->currency),
                'opening_editor' => $opening_editor,
                'opening_edit_date' => $opening_edit_date,
                'currency_opening_balance' => $currency_opening_balance,
                'from' => (int) $rowaccount->opening_from_party !== 0 ? Party::nameOf($rowaccount->opening_from_party) : '-',
            ];
        }

        return view('pages.accountopenings', compact('rows', 'amount_accuracy'));
    }
}
