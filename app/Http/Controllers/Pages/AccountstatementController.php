<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Pages\Reports\AccountStatement;
use App\Models\Account;
use App\Support\AccountCodes;
use App\Support\ChequePayment;
use App\Support\IncomeDocument;
use App\Support\IncomeLedger;
use App\Support\Legacy;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of accountstatement.php — currency ledger of one account. */
class AccountstatementController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $id = (int) $request->query('id', 0);

        $rowaccount = DB::table('tbl_account')->where('id', $id)->first();
        if (! $rowaccount) {
            abort(404);
        }

        $branch = $rowaccount->branch;
        validatepermission($sessionbranch, $branch);

        // a Shareholders account has no entries of its own: its detail is the partners on the Balance Sheet
        if ((int) $rowaccount->type === Account::SHAREHOLDERS) {
            return redirect(url('/balancesheet1'));
        }

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        if ($getfromdate === null || $getfromdate === '') {
            $fromdate = '1970-01-01';
        } else {
            $fromdate = todbdate($getfromdate, '1970-01-01');
        }

        if ($gettodate === null || $gettodate === '') {
            $todate = date('Y-m-d');
        } else {
            $todate = todbdate($gettodate, date('Y-m-d'));
        }

        $range = [$fromdate, $todate];
        $currencyabb = fetchcurrencyabb($rowaccount->currency);
        $branchname = fetchbranchname($rowaccount->branch);
        // FTA plan R1.4: QuickBooks "1010 · Cash"
        $title = $branchname.' : '.AccountCodes::label($rowaccount->code ?? null, (string) $rowaccount->name).' ('.$currencyabb.')';

        // ---- opening balance ----
        if ($getfromdate === null || $getfromdate === '') {
            $fetchbal = fetchaccountbal($id, null, '01/01/1970');
        } else {
            $fetchbal = fetchaccountbal($id, null, date('d/m/Y', strtotime('-1 day', strtotime(str_replace('/', '-', $getfromdate)))));
        }

        $currency_debit = 0;
        $currency_credit = 0;
        if ($fetchbal[1] > 0) {
            $currency_debit = abs($fetchbal[1]);
        } else {
            $currency_credit = abs($fetchbal[1]);
        }
        $currency_balance = $fetchbal[1];

        $opening = compact('currency_debit', 'currency_credit', 'currency_balance');

        // ---- ledger rows (legacy order) ----
        $rows = [];
        $add = function (array $r) use (&$rows) {
            $rows[] = array_merge(['currency_debit' => 0, 'currency_credit' => 0, 'edit' => '', 'name' => ''], $r);
        };
        $editbtn = function (string $page, $rid): string {
            return '<a href="'.url('/'.$page.'?id='.$rid).'"  class="btn btn-warning" target="_blank"><i  style="color:#ffffff" class="fas fa-edit"></i></a>';
        };

        // Cheque (To): expense paid from this bank account
        foreach (DB::table('tbl_expense')->whereBetween('date', $range)->where('bank_account', $id)->get() as $rowexpense) {
            $rowexpensemain = DB::table('tbl_expense_main')->where('id', $rowexpense->expense_id)->first();
            $add([
                'date' => $rowexpense->date, 'time' => $rowexpensemain->created_at ?? null, 'type' => 'Cheque (To)', 'id' => $rowexpensemain->id ?? '', 'memo' => $rowexpense->memo,
                'name' => AccountStatement::counterparty($rowexpense->party, $rowexpense->expense_account),
                'currency_credit' => (float) $rowexpense->total,
                'edit' => $editbtn('editexpense', $rowexpensemain->id ?? ''),
            ]);
        }

        // Cheque (From): paid from this account; a post dated one on its cheque date, as in the balance (App\Support\PostDatedCheque)
        foreach (DB::table('tbl_expense')->whereBetween(DB::raw(PostDatedCheque::expenseBankDate()), $range)->where('expense_account', $id)->get() as $rowexpense) {
            $postdated = ChequePayment::isCheque($rowexpense->payment_mode) && PostDatedCheque::is($rowexpense->chequedate, $rowexpense->date);
            $rowexpensemain = DB::table('tbl_expense_main')->where('id', $rowexpense->expense_id)->first();
            $add([
                'date' => $postdated ? $rowexpense->chequedate : $rowexpense->date, 'time' => $rowexpensemain->created_at ?? null, 'type' => 'Cheque (From)'.($postdated ? PostDatedCheque::statementNote($rowexpense->date) : ''), 'id' => $rowexpense->id, 'memo' => $rowexpense->memo,
                'name' => AccountStatement::counterparty($rowexpense->party, $rowexpense->bank_account),
                'currency_debit' => (float) $rowexpense->total,
                'edit' => $editbtn('editexpense', $rowexpensemain->id ?? ''),
            ]);
        }

        // Income Debit / Credit lines on this income account (App\Support\IncomeDocument), VAT-free: Debit party
        // credits it (legacy side: currency_debit), Credit party gives the income back and debits it
        foreach (IncomeLedger::accountLines($id, $range) as $rowincome) {
            $credit = IncomeDocument::isCredit($rowincome->direction);
            $add([
                'date' => $rowincome->date, 'time' => $rowincome->created_at, 'type' => IncomeLedger::typeLabel($rowincome->direction),
                'id' => IncomeDocument::number($rowincome->income_id), 'memo' => IncomeLedger::lineMemo($rowincome),
                'name' => AccountStatement::counterparty($rowincome->party, 0),
                'currency_debit' => $credit ? 0 : (float) $rowincome->subtotal,
                'currency_credit' => $credit ? (float) $rowincome->subtotal : 0,
                'edit' => $editbtn('editincome', $rowincome->income_id),
            ]);
        }

        // Currency Transaction
        foreach (DB::table('tbl_transaction_currency')->whereBetween(DB::raw(PostDatedCheque::paymentBankDate()), $range)->where('bank_account', $id)->get() as $rowcurrencytransaction) {
            $postdated = PostDatedCheque::isPayment($rowcurrencytransaction);
            $r = ['date' => $postdated ? $rowcurrencytransaction->chequedate : $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'id' => $rowcurrencytransaction->id, 'memo' => $rowcurrencytransaction->memo, 'edit' => $editbtn('edittransactionc', $rowcurrencytransaction->id),
                'name' => AccountStatement::counterparty($rowcurrencytransaction->party, 0)];
            $type = '';
            if ((int) $rowcurrencytransaction->type == 1) {
                $r['currency_debit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Pay';
            } elseif ((int) $rowcurrencytransaction->type == 2) {
                $r['currency_credit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Receive';
            }
            $r['type'] = 'Currency Transaction ('.$type.')'.($postdated ? PostDatedCheque::statementNote($rowcurrencytransaction->date) : '');
            $add($r);
        }

        // Bank Transfer
        $transfers = DB::table('tbl_bank_transfer')->whereBetween('date', $range)
            ->where(function ($q) use ($id) {
                $q->where('from_bank_account', $id)->orWhere('to_bank_account', $id);
            })->get();
        foreach ($transfers as $rowbanktransfer) {
            $r = ['date' => $rowbanktransfer->date, 'time' => $rowbanktransfer->created_at, 'id' => $rowbanktransfer->id, 'memo' => $rowbanktransfer->memo, 'edit' => $editbtn('edittransferbt', $rowbanktransfer->id),
                'name' => AccountStatement::counterparty(0, (int) $rowbanktransfer->from_bank_account === (int) $id ? $rowbanktransfer->to_bank_account : $rowbanktransfer->from_bank_account)];
            $type = '';
            if ((int) $rowbanktransfer->from_bank_account == $id) {
                $r['currency_debit'] = (float) $rowbanktransfer->amount;
                $type = 'From';
            } elseif ((int) $rowbanktransfer->to_bank_account == $id) {
                $r['currency_credit'] = (float) $rowbanktransfer->to_amount;
                $type = 'To';
            }
            $r['type'] = 'Bank Transfer ('.$type.')';
            $add($r);
        }

        // Loan Given (no edit cell in legacy)
        foreach (DB::table('tbl_loan')->whereBetween('date', $range)->where('bank', $id)->get() as $rowloan) {
            $add([
                'date' => $rowloan->date, 'type' => 'Loan Given', 'id' => $rowloan->id, 'memo' => $rowloan->memo,
                'name' => AccountStatement::counterparty($rowloan->party, 0),
                'currency_credit' => (float) $rowloan->amount,
                'edit' => null,
            ]);
        }

        // Loan Repayment (no edit cell in legacy)
        foreach (DB::table('tbl_loan_repayment')->whereBetween('date', $range)->where('bank', $id)->get() as $rowloan) {
            $add([
                'date' => $rowloan->date, 'type' => 'Loan Repayment', 'id' => $rowloan->id, 'memo' => $rowloan->memo ?? '',
                'name' => AccountStatement::counterparty(DB::table('tbl_loan')->where('id', $rowloan->loan_id)->value('party'), 0), // tbl_loan_repayment has no memo column (legacy notice -> blank)
                'currency_debit' => (float) $rowloan->amount,
                'edit' => null,
            ]);
        }

        // Journal (From)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('from_account', $id)->where('from_party', 0)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (From)', 'id' => $rowjournal->id, 'memo' => $rowjournal->memo,
                'name' => AccountStatement::counterparty($rowjournal->to_party, $rowjournal->to_account),
                'currency_debit' => (float) $rowjournal->amount,
                'edit' => $editbtn('editjournal', $rowjournal->id),
            ]);
        }

        // Journal (To)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('to_account', $id)->where('to_party', 0)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (To)', 'id' => $rowjournal->id, 'memo' => $rowjournal->memo,
                'name' => AccountStatement::counterparty($rowjournal->from_party, $rowjournal->from_account),
                'currency_credit' => (float) $rowjournal->amount,
                'edit' => $editbtn('editjournal', $rowjournal->id),
            ]);
        }

        // by date and time: DataTables sorts on the date alone and keeps this order within a day. The rows above
        // keep the legacy sides (money in = credit); each goes on its accounting side, as in the General Ledger:
        // money in = Debit, money out = Credit, and the page's running balance is previous + debit − credit.
        $rows = array_map(fn (array $r): array => array_merge($r, ['currency_debit' => $r['currency_credit'], 'currency_credit' => $r['currency_debit']]),
            sort_chronologically($rows));

        // ---- closing balance (tfoot) ----
        // PORT-ERA FIX: the opening balance plus the period, i.e. the last row's balance. The legacy
        // fetchaccountbal($id, $fromdate, $todate) left the opening out, so a statement from a date showed only the period's net.
        $balance = fetchaccountbal($id, null, $gettodate);

        // Premium & Discount prints sell − buy: a Sell premium in Credit, a Buy premium in Debit, the balance
        // credit-positive (the page's running balance is then previous + credit − debit)
        $creditPositive = Account::isPremiumDiscount($rowaccount);
        if ($creditPositive) {
            $opening['currency_balance'] = Account::capital((float) $opening['currency_balance']);
            $balance[1] = Account::capital((float) $balance[1]);
        }

        return view('pages.accountstatement', compact(
            'id', 'rowaccount', 'branch', 'fromdate', 'todate', 'getfromdate', 'gettodate',
            'amount_accuracy', 'currencyabb', 'branchname', 'title', 'opening', 'rows', 'balance', 'creditPositive'
        ));
    }
}
