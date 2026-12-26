<?php

namespace App\Support;

use App\Models\Account;
use App\Services\JournalEntryService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An Enter Cheque document (tbl_expense_main and its lines tbl_expense): its Payment terms, what it is paid from and
 * what its lines charge. The terms (payment_mode, copied onto every line) are Bank, Cheque, Credit Card, PDC (post
 * dated cheque) or Cash; Credit and Zelle are no longer offered, a document saved with one keeps it. They only say how
 * it was paid (user decision 2026-12-26). What is posted follows from the two sides, each an account or a party, in one
 * list with the values of the journals: an account id or "P-<party id>".
 *
 *  - Paid from, the credit side. An account: its id is in `expense_account` (the columns of tbl_expense are named
 *    backwards: `expense_account` is the account paid from, `bank_account` the one charged) and fetchaccountbals()
 *    takes the total out of it, a PDC on its cheque date (App\Support\PostDatedCheque). `party` is then only a name
 *    on the cheque: the supplier of a received e-invoice, or the party chosen when the form still asked for one.
 *    A party: `expense_account` is 0 and `party` is credited with the total (accounts payable, as by a Fix purchase
 *    bill). That is the QuickBooks "Enter Bill", and what the payment term Credit did.
 *  - The lines, the debit side. An expense or income account, or a bank or cash account, in `bank_account`; or a party
 *    in `line_party`, which is debited (paid). VAT is only charged on the expense and income accounts: money moved to a
 *    bank or a party is no purchase.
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
        self::CASH => 'Cash',
    ];

    /** No longer offered; documents saved with them keep them. */
    private const OLD = [self::CREDIT_PARTY => 'Credit', self::ZELLE => 'Zelle'];

    /** A party in the list of accounts and parties, as in the journals. */
    public const PARTY_PREFIX = JournalEntryService::PARTY_PREFIX;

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

    /** The party of a chosen "P-<id>", 0 for an account. */
    public static function partyOf(mixed $value): int
    {
        return preg_match('/^'.self::PARTY_PREFIX.'(\d+)$/', trim((string) $value), $match) === 1 ? (int) $match[1] : 0;
    }

    /** The value of an account or a party in the list; null for neither. */
    public static function value(mixed $account, mixed $party): ?string
    {
        if ((int) $account > 0) {
            return (string) (int) $account;
        }

        return (int) $party > 0 ? self::PARTY_PREFIX.(int) $party : null;
    }

    /**
     * What to store for the chosen Paid from. $name: the party named on a cheque that an account pays.
     *
     * @return array{0: int, 1: int} [expense_account, party]
     */
    public static function source(mixed $value, mixed $name = 0): array
    {
        if (($party = self::partyOf($value)) > 0) {
            return [0, $party];
        }

        return (int) $value > 0 ? [(int) $value, (int) $name] : [0, 0];
    }

    /**
     * What to store for the account or party chosen on a line.
     *
     * @return array{0: int, 1: int} [bank_account, line_party]
     */
    public static function target(mixed $value): array
    {
        $party = self::partyOf($value);

        return [$party > 0 ? 0 : (int) $value, $party];
    }

    /** Whether the cheque (its header or a line) is paid from its party, not from an account. */
    public static function fromParty(object $row): bool
    {
        return (int) $row->expense_account <= 0 && (int) $row->party > 0;
    }

    /** SQL condition: fromParty() of a tbl_expense line or a tbl_expense_main row ($t: its table or alias). */
    public static function fromPartySql(string $t = 'tbl_expense'): string
    {
        return "({$t}.expense_account = 0 and {$t}.party > 0)";
    }

    /** The Classic options of Paid from: every bank-like account, then the parties. */
    public static function sourceOptions(int|string|null $branch, int|string|null $currency): string
    {
        return fetchselectaccount($branch, 1, 0, $currency).fetchselectparty($branch, 0, $currency, 1);
    }

    /** The Classic options of a line: expense and income accounts, bank and cash accounts, then the parties. */
    public static function lineOptions(int|string|null $branch, int|string|null $currency): string
    {
        return fetchselectaccount($branch, 2, 0, $currency).fetchselectaccount($branch, Account::MONEY_LIST, 0, $currency).fetchselectparty($branch, 0, $currency, 1);
    }

    /**
     * The accounts whose lines carry no VAT: money moved to a bank or to cash.
     *
     * @return list<int>
     */
    public static function vatFreeAccounts(): array
    {
        return DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** SQL condition: this tbl_expense line can carry no VAT ($t: its alias, $a: that of its left joined bank_account). */
    public static function vatFreeSql(string $t = 'e', string $a = 'a'): string
    {
        return "({$t}.line_party > 0 or coalesce({$a}.type, 0) in (".implode(',', Account::MONEY_TYPES).'))';
    }

    /**
     * Whether a line charging this account or party carries no VAT.
     *
     * @param  list<int>|null  $accounts  vatFreeAccounts(), when several lines are asked about
     */
    public static function vatFree(mixed $value, ?array $accounts = null): bool
    {
        return self::partyOf($value) > 0
            || ((int) $value > 0 && in_array((int) $value, $accounts ?? self::vatFreeAccounts(), true));
    }

    /**
     * Why the cheque cannot be saved, or null.
     *
     * @param  int  $bank  expense_account and party, as source() stores them
     * @param  iterable<array{0: int, 1: int}>  $targets  target() of every line
     */
    public static function error(mixed $mode, int $bank, int $party, iterable $targets = []): ?string
    {
        if ($bank <= 0 && $party <= 0) {
            return 'Select the account or party it is paid from.';
        }
        if (self::isCredit($mode) && $bank > 0) {
            return 'Payment terms Credit is owed to a party: choose the party in Paid from, or another payment term.';
        }
        foreach ($targets as [$account, $lineParty]) {
            if ($bank > 0 ? $account === $bank : $lineParty === $party) {
                return ($bank > 0 ? trim((string) fetchaccountname($bank)) : trim((string) fetchpartyname($party)))
                    .' is both what the cheque is paid from and what a line charges. Choose another one for the line.';
            }
        }

        return null;
    }

    /**
     * The cheques paid from a party in a date range (credits) and the ones whose lines pay it (debits), for the party
     * statements: one row per cheque with the total of those lines, exactly what fetchpartbals() counts.
     *
     * @param  array{0: string, 1: string}  $range
     * @return Collection<int, object{id: int, date: string, created_at: string, memo: string, total: float, credit: bool}>
     */
    public static function partyCheques(int $party, array $range): Collection
    {
        $cheques = fn (bool $credit) => DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->when($credit, fn ($q) => $q->where('e.party', $party)->whereRaw(self::fromPartySql('e')), fn ($q) => $q->where('e.line_party', $party))
            ->whereBetween('e.date', $range)
            ->groupBy('m.id', 'm.date', 'm.created_at', 'm.memo')
            ->orderBy('m.id')
            ->get(['m.id', 'm.date', 'm.created_at', 'm.memo', DB::raw('sum(e.total) as total')])
            ->each(function (object $row) use ($credit): void {
                $row->credit = $credit;
            });

        return $cheques(true)->concat($cheques(false));
    }

    /** "Cheque (From)" / "Cheque (To)" of a partyCheques() row, as a journal and the account statement name their sides. */
    public static function partyChequeType(object $row): string
    {
        return $row->credit ? 'Cheque (From)' : 'Cheque (To)';
    }

    /** What a list shows for the party a cheque is paid from. */
    public static function partyText(mixed $party): string
    {
        return 'Party > '.trim((string) fetchpartyname((int) $party));
    }

    /** The parties of a cheque: the one of its header, else the ones its lines pay. */
    public static function partyNames(object $main): string
    {
        $ids = (int) $main->party > 0 ? [(int) $main->party]
            : DB::table('tbl_expense')->where('expense_id', $main->id)->where('line_party', '>', 0)->orderBy('id')->pluck('line_party')->unique()->all();

        return implode(', ', array_map(fn ($id) => trim((string) fetchpartyname($id)), $ids));
    }
}
