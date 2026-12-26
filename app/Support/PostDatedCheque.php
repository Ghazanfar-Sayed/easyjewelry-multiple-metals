<?php

namespace App\Support;

use App\Services\TrialBalanceService;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: a post dated cheque the company issued — written today, payable by the bank from a later
 * cheque date. The expense, the VAT and the party count on the document's date, as ever; the bank account goes down
 * on the cheque date. In between the money is owed: the "Post Dated Cheques Issued" liability (TrialBalanceService
 * line 'pdc_issued').
 *
 *   on the document's date   Dr expense / party      Cr Post Dated Cheques Issued
 *   on the cheque date       Dr Post Dated Cheques Issued      Cr bank
 *
 * Nothing is posted or run on the day: every balance is added up from the documents by date, so the bank takes the
 * cheque by itself once the report's date reaches it. Only what the user marks as PDC is one (user decision
 * 2026-12-23): Enter Cheque with the term PDC (tbl_expense.payment_mode 7) and money paid out with a currency
 * transaction of the method PDC (type 1, method 6); an ordinary cheque is paid at once, whatever its cheque date. A PDC
 * received (type 2) is only listed (App\Services\PostDatedTransactions): its bank is not held back.
 */
final class PostDatedCheque
{
    /** tbl_transaction_currency.method: an ordinary cheque, a post dated one. */
    public const METHOD_CHEQUE = 4;

    public const METHOD_PDC = 6;

    /** tbl_transaction_currency.type of money paid out. */
    private const PAID = 1;

    /** Whether a currency transaction of this method has a cheque number and date. */
    public static function isChequeMethod(mixed $method): bool
    {
        return in_array((int) $method, [self::METHOD_CHEQUE, self::METHOD_PDC], true);
    }

    /** SQL condition: this tbl_expense line is a post dated cheque ($t: its table or alias). One paid from a party has no bank to wait for: the party counts on the document's date. */
    public static function expenseSql(string $t = 'tbl_expense'): string
    {
        return "({$t}.payment_mode = ".ChequePayment::PDC." and {$t}.expense_account > 0 and {$t}.chequedate > {$t}.date)";
    }

    /** SQL condition: this tbl_transaction_currency row is a post dated cheque paid out. */
    public static function paymentSql(string $t = 'tbl_transaction_currency'): string
    {
        return "({$t}.type = ".self::PAID." and {$t}.method = ".self::METHOD_PDC." and {$t}.to_party = 0 and {$t}.chequedate > {$t}.date)";
    }

    /** SQL: the day the bank pays a tbl_expense line. */
    public static function expenseBankDate(string $t = 'tbl_expense'): string
    {
        return 'case when '.self::expenseSql($t)." then {$t}.chequedate else {$t}.date end";
    }

    /** SQL: the day a tbl_transaction_currency row moves its bank. */
    public static function paymentBankDate(string $t = 'tbl_transaction_currency'): string
    {
        return 'case when '.self::paymentSql($t)." then {$t}.chequedate else {$t}.date end";
    }

    /** The cheque date to store (tbl_expense_main.chequedate, copied onto every line): null for any payment term but PDC. */
    public static function date(mixed $mode, mixed $chequedate): ?string
    {
        return ChequePayment::isPdc($mode) && trim((string) $chequedate) !== '' ? todbdate((string) $chequedate, null) : null;
    }

    /** Why a PDC cannot be saved, or null: it needs a cheque date after the document's date ($pdc: whether it is one). */
    public static function error(bool $pdc, ?string $chequedate, ?string $date): ?string
    {
        return $pdc && ! self::is($chequedate, $date) ? self::DATE_ERROR : null;
    }

    public const DATE_ERROR = 'A PDC needs a cheque date after the date of the document. For a cheque of the same day choose Cheque.';

    /** Whether a tbl_expense line is a post dated cheque (expenseSql() for a loaded row). */
    public static function isExpense(object $row): bool
    {
        return ChequePayment::isPdc($row->payment_mode) && (int) $row->expense_account > 0 && self::is($row->chequedate, $row->date);
    }

    /** Whether the cheque date is after the document's date. */
    public static function is(mixed $chequedate, mixed $date): bool
    {
        return (string) $chequedate !== '' && substr((string) $chequedate, 0, 10) > substr((string) $date, 0, 10);
    }

    /** Whether a tbl_transaction_currency row is a post dated cheque paid out (paymentSql() for a loaded row). */
    public static function isPayment(object $row): bool
    {
        return (int) $row->type === self::PAID && (int) $row->method === self::METHOD_PDC && (int) $row->to_party === 0
            && self::is($row->chequedate, $row->date);
    }

    /** What the bank statement adds to the type of a cheque it shows on its cheque date. */
    public static function statementNote(mixed $issued): string
    {
        return ' (post dated, issued '.date('d/m/Y', strtotime((string) $issued)).')';
    }

    /** "2400 · Post Dated Cheques Issued": the liability as the Trial Balance and the Chart of Accounts name it. */
    public static function label(bool $withCode = true): string
    {
        $name = TrialBalanceService::SYSTEM['pdc_issued'][0];

        return $withCode ? AccountCodes::label(AccountCodes::system('pdc_issued'), $name) : $name;
    }

    /**
     * The liability in the base currency, positive while the cheques are owed: what was issued up to the To date and
     * the bank has not paid by then; with a From date, the movement of the period. The rates are the Trial Balance's:
     * a cheque's own, today's for a currency transaction.
     */
    public static function balance(?string $fromdate, ?string $todate, int|string|null $branch = null): float
    {
        $range = [todbdate($fromdate, '1970-01-01'), todbdate($todate, date('Y-m-d'))];

        $expenses = fn () => branch_scope(DB::table('tbl_expense as e')->leftJoin('tbl_expense_main as m', 'm.id', '=', 'e.expense_id'), 'm.branch', $branch)
            ->whereRaw(self::expenseSql('e'));
        $payments = fn () => branch_scope(DB::table('tbl_transaction_currency as tc')->leftJoin('tbl_currency as c', 'c.id', '=', 'tc.currency'), 'tc.branch', $branch)
            ->whereRaw(self::paymentSql('tc'));

        $total = 0.0;
        foreach ([
            [$expenses, 'e', 'coalesce(e.total, 0) * coalesce(e.exchangerate, 1)'],
            [$payments, 'tc', 'coalesce(tc.amount, 0) * coalesce(c.exchange_rate, 1)'],
        ] as [$cheques, $t, $amount]) {
            $total += (float) $cheques()->whereBetween($t.'.date', $range)->sum(DB::raw($amount))
                - (float) $cheques()->whereBetween($t.'.chequedate', $range)->sum(DB::raw($amount));
        }

        return $total;
    }
}
