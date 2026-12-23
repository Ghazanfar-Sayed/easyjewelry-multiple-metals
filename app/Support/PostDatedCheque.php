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
 * cheque by itself once the report's date reaches it. The cheques issued are Enter Cheque with the term Cheque
 * (tbl_expense.payment_mode 1) and money paid out by cheque with a currency transaction (type 1, method 4). A cheque
 * date that is empty or not after the document's date is no post dated cheque. Cheques received are not held back.
 */
final class PostDatedCheque
{
    /** tbl_transaction_currency: money paid out (type 1) by cheque (method 4). */
    private const PAID = 1;

    private const CHEQUE = 4;

    /** SQL condition: this tbl_expense line is a post dated cheque ($t: its table or alias). */
    public static function expenseSql(string $t = 'tbl_expense'): string
    {
        return "({$t}.payment_mode = ".ChequePayment::BUY_AND_PAY." and {$t}.chequedate > {$t}.date)";
    }

    /** SQL condition: this tbl_transaction_currency row is a post dated cheque paid out. */
    public static function paymentSql(string $t = 'tbl_transaction_currency'): string
    {
        return "({$t}.type = ".self::PAID." and {$t}.method = ".self::CHEQUE." and {$t}.to_party = 0 and {$t}.chequedate > {$t}.date)";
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

    /** The cheque date to store (tbl_expense_main.chequedate, copied onto every line): null when none, or for any other payment term. */
    public static function date(mixed $mode, mixed $chequedate): ?string
    {
        return ChequePayment::isCheque($mode) && trim((string) $chequedate) !== '' ? todbdate((string) $chequedate, null) : null;
    }

    /** Why the cheque date cannot be saved, or null. */
    public static function error(?string $chequedate, ?string $date): ?string
    {
        return $chequedate !== null && $date !== null && substr($chequedate, 0, 10) < substr($date, 0, 10)
            ? 'The cheque date cannot be before the date of the voucher.' : null;
    }

    /** Whether the cheque date is after the document's date. */
    public static function is(mixed $chequedate, mixed $date): bool
    {
        return (string) $chequedate !== '' && substr((string) $chequedate, 0, 10) > substr((string) $date, 0, 10);
    }

    /** Whether a tbl_transaction_currency row is a post dated cheque paid out (paymentSql() for a loaded row). */
    public static function isPayment(object $row): bool
    {
        return (int) $row->type === self::PAID && (int) $row->method === self::CHEQUE && (int) $row->to_party === 0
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
