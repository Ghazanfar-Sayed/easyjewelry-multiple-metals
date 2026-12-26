<?php

namespace App\Models;

use App\Services\CorporateTaxService;
use App\Support\PurchaseFixingPremium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_account` table.
 *
 * Shareholders: every branch has one account of type SHAREHOLDERS. It holds nothing itself: its
 * balance is the total of the partner parties of its branch (fetchshareholdersbal()), the way a
 * receivables account is the total of its customers. So it takes no opening and no postings, it
 * stays out of the account pickers, and its name and description can be edited but it cannot be
 * deleted. The partner parties keep their metal, money, statements and openings.
 */
class Account extends Model
{
    /** tbl_account.type of a Shareholders' Equity account (accounttypename()). */
    public const SHAREHOLDERS = 11;

    /** tbl_account.type of a bank account. */
    public const BANK = 1;

    /** tbl_account.type of a cash account: cash on hand, petty cash, a safe or a till. */
    public const CASH = 12;

    /** The accounts that hold money: whatever adds up or lists the bank accounts takes cash with them. */
    public const MONEY_TYPES = [self::BANK, self::CASH];

    /** The $type of fetchselectaccount() that lists MONEY_TYPES (1: every bank-like account, 2: expense and income). */
    public const MONEY_LIST = 3;

    /** SQL order of the account types in a list: their codes, Cash right after Bank (typeOrder() in PHP). */
    public const TYPE_ORDER_SQL = 'if(type = '.self::CASH.', '.self::BANK.'.5, type)';

    /** Name a new Shareholders account gets, and the reports' label when a branch has none. */
    public const SHAREHOLDERS_NAME = 'Shareholders';

    /** The two Chart of Accounts sections that are not an account type. */
    public const CHART_PARTY = 'party';

    public const CHART_VAT = 'vat';

    /** The Chart of Accounts filter that shows the Bank and the Cash section together. */
    public const CHART_MONEY = 'money';

    protected $table = 'tbl_account';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** QuickBooks: an account and its sub-accounts go at most five levels deep (top level included). */
    public const MAX_DEPTH = 5;

    /** id => [parent_account, name] of every account, loaded once and again after a change. */
    private static ?array $tree = null;

    /**
     * Where an account is posted to (the same sources as fetchaccountbals()): [table, column, the
     * column that says the row's "account" is a party instead (journal), or null].
     */
    public const POSTINGS = [
        ['tbl_expense', 'expense_account', null],
        ['tbl_expense', 'bank_account', null],
        ['tbl_expense_main', 'expense_account', null],
        // Income Debit / Credit lines (App\Support\IncomeDocument)
        ['tbl_income', 'account', null],
        ['tbl_transaction_currency', 'bank_account', null],
        ['tbl_bank_transfer', 'from_bank_account', null],
        ['tbl_bank_transfer', 'to_bank_account', null],
        ['tbl_loan', 'bank', null],
        ['tbl_loan_repayment', 'bank', null],
        ['tbl_journal', 'to_account', 'to_party'],
        ['tbl_journal', 'from_account', 'from_party'],
    ];

    /** Has anything been posted to the account (an expense, a receipt / payment, a transfer, a loan, a journal)? */
    public static function hasTransactions(int|string $id): bool
    {
        foreach (self::POSTINGS as [$table, $column, $partyFlag]) {
            $query = DB::table($table)->where($column, (int) $id);
            if ($partyFlag !== null) {
                $query->where($partyFlag, 0);
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why the account cannot be deleted, or null when it can: the Shareholders account, an account of a
     * Corporate Tax provision journal, or an account with transactions (an opening balance alone does
     * not lock it). Used by both UIs' Delete buttons and by every delete path on the server.
     */
    public static function deleteRefusal(int|string $id): ?string
    {
        $account = DB::table('tbl_account')->where('id', (int) $id)->first();
        if ($account === null) {
            return null;
        }
        if ((int) $account->type === self::SHAREHOLDERS) {
            return 'The total of the partner parties: it can be edited but not deleted';
        }
        if (($year = CorporateTaxService::lockedAccount((int) $id)) !== null) {
            return 'Used by the Corporate Tax provision for FY '.$year.': it cannot be deleted';
        }
        if (self::hasTransactions($id)) {
            return 'This account has transactions: it cannot be deleted';
        }

        return null;
    }

    protected static function booted(): void
    {
        // false cancels the delete: a Shareholders account, or one with transactions, never goes
        static::deleting(fn (Account $account) => self::deleteRefusal($account->id) === null);
        static::deleted(fn (Account $account) => self::releaseSubAccounts($account->id, (int) $account->parent_account));
        static::saved(fn () => self::flushTree());
    }

    public function isShareholders(): bool
    {
        return (int) $this->type === self::SHAREHOLDERS;
    }

    /** The type of a sub account, which every account under it takes. Null when there is no such sub account. */
    public static function subAccountType(int|string|null $id): ?int
    {
        $type = DB::table('tbl_subaccount')->where('id', (int) $id)->value('type');

        return $type === null ? null : (int) $type;
    }

    /**
     * Editing an account (QuickBooks: the detail type can change, the account type cannot): why
     * detail type $sub (a tbl_subaccount id, empty = none) cannot be given to an account of $type,
     * or null when it can. A Shareholders account has no detail type; the one the account has now
     * ($current, its parentcategory) may always stay.
     */
    public static function detailTypeError(int $type, int|string|null $sub, int|string|null $current = null): ?string
    {
        if ((int) $sub === 0 || ($current !== null && (int) $sub === (int) $current && (int) $current !== $type)) {
            return null;
        }
        if ($type === self::SHAREHOLDERS) {
            return 'A Shareholders account has no detail type';
        }

        $subType = self::subAccountType($sub);

        return match (true) {
            $subType === null => 'This detail type does not exist',
            $subType !== $type => 'Choose a detail type of the account\'s own type ('.accounttypename($type).')',
            default => null,
        };
    }

    /**
     * QuickBooks: deleting a parent moves its sub-accounts up one level, to the deleted account's
     * own parent (or the top level). Without $parent it is read from the row, so call it before
     * the delete; the Eloquent delete passes it and runs after.
     */
    public static function releaseSubAccounts(int|string $id, ?int $parent = null): void
    {
        $parent ??= (int) DB::table('tbl_account')->where('id', (int) $id)->value('parent_account');

        DB::table('tbl_account')->where('parent_account', (int) $id)->update(['parent_account' => $parent]);
        self::flushTree();
    }

    /** Forget the loaded tree after accounts were added, renamed, moved or deleted. */
    public static function flushTree(): void
    {
        self::$tree = null;
    }

    /** @return array<int, array{0: int, 1: string}> */
    private static function tree(int|string|null $mustHave = null): array
    {
        if (self::$tree === null || ($mustHave && ! isset(self::$tree[(int) $mustHave]))) {
            self::$tree = DB::table('tbl_account')->get(['id', 'parent_account', 'name'])
                ->mapWithKeys(fn ($a) => [(int) $a->id => [(int) $a->parent_account, (string) $a->name]])->all();
        }

        return self::$tree;
    }

    /** The ids from the account up to its top-level ancestor, the account first. Cycle safe. */
    public static function lineage(int|string $id): array
    {
        $tree = self::tree($id);
        $chain = [];

        for ($id = (int) $id; $id > 0 && isset($tree[$id]) && ! in_array($id, $chain, true); $id = $tree[$id][0]) {
            $chain[] = $id;
        }

        return $chain;
    }

    /** 1 for a top-level account, 2 for its sub-account, ... */
    public static function depth(int|string $id): int
    {
        return max(1, count(self::lineage($id)));
    }

    /** Every account below this one, at any level. */
    public static function descendantIds(int|string $id): array
    {
        $children = [];
        foreach (self::tree($id) as $child => [$parent]) {
            $children[$parent][] = $child;
        }

        $found = [];
        $queue = $children[(int) $id] ?? [];
        while ($queue) {
            $next = array_shift($queue);
            if ($next === (int) $id || in_array($next, $found, true)) {
                continue;
            }
            $found[] = $next;
            array_push($queue, ...($children[$next] ?? []));
        }

        return $found;
    }

    /** How many levels the account and its sub-accounts take: 1 for an account without any. */
    public static function subtreeHeight(int|string $id): int
    {
        $base = self::depth($id);
        $height = 1;
        foreach (self::descendantIds($id) as $child) {
            $height = max($height, self::depth($child) - $base + 1);
        }

        return $height;
    }

    /** QuickBooks full name: "Utilities:Electricity:Shop"; the plain name for a top-level account. */
    public static function fullName(int|string $id): string
    {
        $tree = self::tree($id);

        return implode(':', array_map(fn (int $a) => $tree[$a][1], array_reverse(self::lineage($id))));
    }

    /** "Sub-account of Utilities:Electricity", or null for a top-level account. */
    public static function subAccountOf(int|string $id): ?string
    {
        $parent = self::tree($id)[(int) $id][0] ?? 0;

        return $parent > 0 && isset(self::tree()[$parent]) ? 'Sub-account of '.self::fullName($parent) : null;
    }

    /**
     * The accounts a sub-account of this type and branch can sit under: same type, same branch,
     * never a Shareholders account, never the account itself or one of its own sub-accounts, and
     * only where the result stays within MAX_DEPTH levels. id => full name, sorted by it.
     *
     * @return array<int, string>
     */
    public static function parentOptions(int|string|null $type, int|string|null $branch = null, int|string|null $exceptId = null): array
    {
        if (! $type || (int) $type === self::SHAREHOLDERS) {
            return [];
        }

        self::flushTree();

        $except = [];
        $height = 1;
        if ($exceptId) {
            $except = [(int) $exceptId, ...self::descendantIds($exceptId)];
            $height = self::subtreeHeight($exceptId);
        }

        $options = [];
        $ids = DB::table('tbl_account')->where('type', (int) $type)
            ->when($branch, fn ($q) => $q->where('branch', (int) $branch))
            ->pluck('id');

        foreach ($ids as $id) {
            if (in_array((int) $id, $except, true) || self::depth($id) + $height > self::MAX_DEPTH) {
                continue;
            }
            $options[(int) $id] = self::fullName($id);
        }

        natcasesort($options);

        return $options;
    }

    /**
     * Every account a new sub-account can sit under, for the Classic add form, which narrows the
     * list to the chosen type and branch in the browser. Only the branch's for a branch user.
     *
     * @return list<array{id: int, type: int, branch: int, name: string}>
     */
    public static function parentCandidates(int|string|null $branch = null): array
    {
        self::flushTree();

        $candidates = [];
        $accounts = DB::table('tbl_account')->where('type', '<>', self::SHAREHOLDERS)
            ->when($branch, fn ($q) => $q->where('branch', (int) $branch))
            ->get(['id', 'type', 'branch']);

        foreach ($accounts as $account) {
            if (self::depth($account->id) < self::MAX_DEPTH) {
                $candidates[] = ['id' => (int) $account->id, 'type' => (int) $account->type, 'branch' => (int) $account->branch, 'name' => self::fullName($account->id)];
            }
        }

        usort($candidates, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $candidates;
    }

    /** Why this parent cannot take this account, or null when it can (0 = no parent is always fine). */
    public static function parentError(int|string|null $parent, int|string $type, int|string $branch, int|string|null $selfId = null): ?string
    {
        $parent = (int) $parent;
        if ($parent === 0) {
            return null;
        }

        $row = DB::table('tbl_account')->where('id', $parent)->first(['id', 'type', 'branch']);
        self::flushTree();
        $loop = $selfId && ($parent === (int) $selfId || in_array($parent, self::descendantIds($selfId), true));

        return match (true) {
            $row === null => 'The parent account does not exist',
            (int) $type === self::SHAREHOLDERS || (int) $row->type === self::SHAREHOLDERS => 'A Shareholders account has no sub-accounts',
            (int) $row->type !== (int) $type => 'A sub-account must have the same account type as its parent',
            (int) $row->branch !== (int) $branch => 'A sub-account must be in the same branch as its parent',
            $loop => 'An account cannot be a sub-account of itself or of one of its own sub-accounts',
            ! array_key_exists($parent, self::parentOptions($type, $branch, $selfId)) => 'Sub-accounts go at most '.self::MAX_DEPTH.' levels deep',
            default => null,
        };
    }

    /**
     * The Type filter of the Chart of Accounts: its sections in report order. Opening Balance
     * Equities (type 10) is not there, as the report never lists it.
     *
     * @return array<int|string, string>
     */
    public static function chartTypeOptions(): array
    {
        $options = [self::CHART_PARTY => 'Party Balance', self::CHART_MONEY => 'Bank & Cash'];

        foreach ([self::BANK, self::CASH, 2, 3, 4, 5, 6, 7, 8, 9, self::SHAREHOLDERS] as $type) {
            $options[$type] = accounttypename($type);
        }

        return $options + [self::CHART_VAT => 'Federal Tax Authority'];
    }

    /** Where a type sorts in a list: its code, Cash right after Bank. */
    public static function typeOrder(int $type): float
    {
        return $type === self::CASH ? self::BANK + 0.5 : (float) $type;
    }

    /**
     * The account types a chosen Chart of Accounts filter lists: null for every type, [] for a section
     * that is not an account type (parties, VAT).
     *
     * @return list<int>|null
     */
    public static function chartTypes(int|string|null $filter): ?array
    {
        return match (true) {
            $filter === null || $filter === '' => null,
            $filter === self::CHART_MONEY => self::MONEY_TYPES,
            is_numeric($filter) => [(int) $filter],
            default => [],
        };
    }

    /**
     * What a report prints for a partner's or Shareholders balance: what the company owes its owners
     * is positive, a shortfall negative. Statements and the Trial Balance keep the ledger's sign.
     */
    public static function capital(float $balance): float
    {
        return 0.0 - $balance; // not -$balance: number_format() prints a negative zero as -0.00
    }

    /**
     * The branch's "Premium & Discount" account (App\Support\PurchaseFixingPremium): a Sell premium is
     * its credit, a Buy premium its debit, and the reports print it as sell − buy, so an income is plus
     * (user decision 2026-12-10, this account only). The ledger, the Trial Balance and the P&L keep their sign.
     */
    public static function isPremiumDiscount(object|array|null $row): bool
    {
        $row = (object) ($row ?? []);

        return (int) ($row->type ?? 0) === PurchaseFixingPremium::ACCOUNT_TYPE
            && trim((string) ($row->name ?? '')) === PurchaseFixingPremium::ACCOUNT_NAME;
    }

    /** The balance a list or report prints: capital and Premium & Discount credit-positive, the rest as in the ledger. */
    public static function shownBalance(object|array|null $row, float $balance): float
    {
        $type = (int) (((object) ($row ?? []))->type ?? 0);

        return $type === self::SHAREHOLDERS || self::isPremiumDiscount($row) ? self::capital($balance) : $balance;
    }

    /** Give every branch without one a Shareholders account. Safe to run again. */
    public static function ensureShareholders(): void
    {
        foreach (DB::table('tbl_branch')->orderBy('id')->pluck('id') as $branch) {
            if (DB::table('tbl_account')->where('branch', $branch)->where('type', self::SHAREHOLDERS)->exists()) {
                continue;
            }

            DB::table('tbl_account')->insert([
                'name' => self::SHAREHOLDERS_NAME,
                'type' => self::SHAREHOLDERS,
                'parentcategory' => self::SHAREHOLDERS,
                'description' => 'The total of the partner parties of this branch.',
                'currency' => 1,
                'branch' => $branch,
                'opening_edit_date' => date('Y-m-d'),
                'opening_editor' => 0,
                'currency_opening_balance' => 0,
            ]);
        }
    }

    /** What a report calls the one Shareholders line: the account's own name, as it may be renamed. */
    public static function shareholdersLabel(int|string|null $branch = null): string
    {
        return (string) (branch_scope(DB::table('tbl_account')->where('type', self::SHAREHOLDERS), 'branch', $branch)
            ->orderBy('id')->value('name') ?? self::SHAREHOLDERS_NAME);
    }
}
