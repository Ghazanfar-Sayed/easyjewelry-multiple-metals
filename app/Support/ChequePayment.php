<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Payment terms of an Enter Cheque document (tbl_expense_main.payment_mode, copied onto every
 * tbl_expense line): Bank, Cheque, Credit Card, PDC (post dated cheque) or Credit (user decision 2026-12-23; Cash and
 * Zelle are no longer offered, a document saved with one keeps it). They post in two ways, the
 * QuickBooks split between "Write Checks / Expense" and "Enter Bill":
 *
 *  - every term but Credit (BUY_AND_PAY = Cheque = 1, every cheque saved before this column): paid now from the bank in
 *    `expense_account` (the columns of tbl_expense are named backwards: `expense_account` is the
 *    bank, `bank_account` the expense account charged). fetchaccountbals() takes the total out of
 *    that bank; the party, if any, is only a name on the cheque. A PDC is paid from the bank too, but on its cheque
 *    date (App\Support\PostDatedCheque).
 *  - CREDIT_PARTY (2, Credit): bought on credit from `party` (accounts payable): no bank, so
 *    `expense_account` is 0 and no bank moves; fetchpartbals() credits the party with the total
 *    (the same side as a Fix purchase bill), the party statement shows it as "Cheque (Credit)",
 *    and the trial balance / general ledger post it to the party instead of a bank. The party is
 *    paid later with an ordinary currency payment.
 *
 * Either way the expense lines charge their accounts and carry their VAT as before.
 */
class ChequePayment
{
    public const BUY_AND_PAY = 1;

    public const CREDIT_PARTY = 2;

    public const CASH = 3;

    public const BANK_WIRE = 4;

    public const CARD = 5;

    public const ZELLE = 6;

    /** Post dated cheque: the bank pays on the cheque date. */
    public const PDC = 7;

    /** The terms to choose from, in this order. */
    public const OPTIONS = [
        self::BANK_WIRE => 'Bank',
        self::BUY_AND_PAY => 'Cheque',
        self::CARD => 'Credit Card',
        self::PDC => 'PDC',
        self::CREDIT_PARTY => 'Credit',
    ];

    /** No longer offered; documents saved with them keep them. */
    private const OLD = [self::CASH => 'Cash', self::ZELLE => 'Zelle'];

    /**
     * The terms to choose from, with the document's own when it is one no longer offered.
     *
     * @return array<int, string>
     */
    public static function options(mixed $stored = null): array
    {
        return self::OPTIONS + array_intersect_key(self::OLD, [(int) $stored => true]);
    }

    /** A posted / stored mode; anything unknown (an old row, a missing field) is Cheque. */
    public static function mode(mixed $value): int
    {
        return isset((self::OPTIONS + self::OLD)[(int) $value]) ? (int) $value : self::BUY_AND_PAY;
    }

    public static function isCredit(mixed $value): bool
    {
        return self::mode($value) === self::CREDIT_PARTY;
    }

    public static function label(mixed $value): string
    {
        return (self::OPTIONS + self::OLD)[self::mode($value)];
    }

    /** Whether the document is paid with a bank cheque (Cheque or PDC), so it has a cheque number. */
    public static function isCheque(mixed $value): bool
    {
        return in_array(self::mode($value), [self::BUY_AND_PAY, self::PDC], true);
    }

    /** Whether the document is a post dated cheque, so it has a cheque date. */
    public static function isPdc(mixed $value): bool
    {
        return self::mode($value) === self::PDC;
    }

    /** The cheque number to store (tbl_expense_main.chequenumber): what was typed, '' for any other payment term. */
    public static function number(mixed $mode, mixed $number): string
    {
        return self::isCheque($mode) ? mb_substr(trim((string) $number), 0, 200) : '';
    }

    /**
     * The bank and party to store: a Credit cheque keeps no bank.
     *
     * @return array{0: int, 1: int} [expense_account (bank), party]
     */
    public static function accounts(mixed $mode, mixed $bank, mixed $party): array
    {
        return [self::isCredit($mode) ? 0 : (int) $bank, (int) $party];
    }

    /** Why the cheque cannot be saved, or null: Credit needs its party, every other term the account it is paid from. */
    public static function error(mixed $mode, mixed $bank, mixed $party): ?string
    {
        if (self::isCredit($mode)) {
            return (int) $party > 0 ? null : 'Select the party to credit (Payment terms: Credit).';
        }

        return (int) $bank > 0 ? null : 'Select the bank or cash account it is paid from.';
    }

    /**
     * The Credit Party cheques of a party in a date range, for the party statements: one row per
     * cheque with the total of its lines (exactly what fetchpartbals() credits the party with).
     *
     * @param  array{0: string, 1: string}  $range
     * @return Collection<int, object{id: int, date: string, created_at: string, memo: string, total: float}>
     */
    public static function partyCredits(int $party, array $range): Collection
    {
        return DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->where('e.party', $party)
            ->where('e.payment_mode', self::CREDIT_PARTY)
            ->whereBetween('e.date', $range)
            ->groupBy('m.id', 'm.date', 'm.created_at', 'm.memo')
            ->orderBy('m.id')
            ->get(['m.id', 'm.date', 'm.created_at', 'm.memo', DB::raw('sum(e.total) as total')]);
    }

    /** What the Bank column of a list shows for a Credit Party cheque. */
    public static function creditText(mixed $party): string
    {
        return 'Credit Party: '.fetchpartyname((int) $party);
    }
}
