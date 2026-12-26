<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\Expenses\Schemas\ExpenseForm;
use App\Filament\Resources\Expenses\Tables\ExpensesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Account;
use App\Models\ExpenseMain;
use App\Support\AccountCodes;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for viewexpenses.php ("Cheques > View Cheques") plus the
 * enterexpense.php / editexpense.php entry pages ("Enter Cheque" / "Edit Cheque").
 *
 * The static option builders below reproduce the legacy <select> helpers
 * (fetchselectaccount / fetchselectparty / fetchselectoption) as Filament option
 * arrays; the Journal and Order resources reuse them.
 */
class ExpenseResource extends Resource
{
    use HasPermissions;

    /** Role permissions cheque.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'cheque';

    protected static ?string $model = ExpenseMain::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Cheques';

    protected static ?string $modelLabel = 'cheque';

    protected static ?string $pluralModelLabel = 'Cheques';

    protected static ?string $navigationLabel = 'View Cheques';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewexpenses.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewexpenses');
    }

    public static function form(Schema $schema): Schema
    {
        return ExpenseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExpensesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenses::route('/'),
            'create' => CreateExpense::route('/create'),
            'view' => ViewExpense::route('/{record}'),
            'edit' => EditExpense::route('/{record}/edit'),
        ];
    }

    // ------------------------------------------------------------------
    // Legacy select helpers as option arrays (shared with Journals / Orders)
    // ------------------------------------------------------------------

    /** Legacy "SHOW TABLE STATUS" next auto-increment shown as the read-only document number. */
    public static function nextId(string $table): string
    {
        $row = DB::select("SHOW TABLE STATUS LIKE '".$table."'")[0] ?? null;

        return (string) ($row->Auto_increment ?? '');
    }

    /** fetchselectoption("tbl_currency", "id", "currency_abbreviation") */
    public static function currencyOptions(): array
    {
        return DB::table('tbl_currency')->orderBy('id')->pluck('currency_abbreviation', 'id')->all();
    }

    /** ajaxedit type 2: the exchange rate the hidden "Exchange Rate" input was set to. */
    public static function exchangeRate(int|string|null $currency): float
    {
        return (float) (DB::table('tbl_currency')->where('id', (int) $currency)->value('exchange_rate') ?? 1);
    }

    /** All branches for branch-0 users, otherwise only the user's own branch (legacy "choose branch" modal / validatepermission). */
    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** Branch preselected on the create page: the user's own branch, else ?branch= (0 / missing = choose). */
    public static function defaultBranch(): ?int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }

        $branch = (int) request()->query('branch');

        return $branch > 0 ? $branch : null;
    }

    /** True when a branch-restricted user tries to post to another branch (legacy validatepermission()). */
    public static function branchForbidden(int|string|null $branch): bool
    {
        return Legacy::branch() !== 0 && (int) $branch !== Legacy::branch();
    }

    /**
     * fetchselectaccount($branch, $type, 0, $currency) as [id => "Type > [Sub > ]Name (balance ABB)"].
     * $type 1 = bank-like accounts (type not in 2,3,4), 2 = expense / income accounts (type in 2,3,4),
     * Account::MONEY_LIST = Bank and Cash only.
     * Null / 0 branch or currency = no filter (legacy sentinel). Cached per request: the
     * balances are expensive and Livewire re-evaluates option closures on every render.
     */
    public static function accountOptions(int|string|null $branch, int $type, int|string|null $currency = 0): array
    {
        static $cache = [];
        $key = ((string) $branch).'|'.$type.'|'.((string) $currency);

        if (! isset($cache[$key])) {
            $out = [];
            foreach (self::accountQuery($branch, $type, $currency)->get() as $row) {
                $out[$row->id] = self::accountLabel($row);
            }
            $cache[$key] = $out;
        }

        return $cache[$key];
    }

    /** The accounts accountOptions() lists. */
    protected static function accountQuery(int|string|null $branch, int $type, int|string|null $currency = 0): Builder
    {
        $query = DB::table('tbl_account');
        match ($type) {
            1 => $query->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS]),
            Account::MONEY_LIST => $query->whereIn('type', Account::MONEY_TYPES),
            default => $query->whereIn('type', [2, 3, 4]),
        };
        Legacy::scope($query, 'currency', $currency);
        Legacy::scope($query, 'branch', $branch);

        return $query;
    }

    /**
     * Accounts and parties in one select (a cheque's Paid from, and its lines), values as in the journals: an account id
     * or "P-<party id>". The accounts of the given accountOptions() types, then the parties: with a search the matching
     * ones, without one the first of them, so the open list shows that a party can be chosen too.
     *
     * @param  list<int>  $types
     */
    public static function sideOptions(array $types, int|string|null $branch, int|string|null $currency, string $search = ''): array
    {
        $out = [];
        foreach ($types as $type) {
            $out += self::accountOptions($branch, $type, $currency);
        }
        $search = trim($search);
        if ($search !== '') {
            $out = array_filter($out, fn (string $label) => stripos($label, $search) !== false);
        }

        // once per request: every line of the cheque asks for the same list on every render
        return $out + once(fn () => self::partySearch($search, $branch, $currency, prefixed: true));
    }

    /** The label of a sideOptions() value; null when it is not one, so the select refuses it. */
    public static function sideLabel(mixed $value, array $types, int|string|null $branch, int|string|null $currency): ?string
    {
        if (($party = ChequePayment::partyOf($value)) > 0) {
            $query = DB::table('tbl_party')->where('id', $party);
            Legacy::scope($query, 'currency', $currency);
            Legacy::scope($query, 'branch', $branch);

            return ($row = $query->first()) !== null ? self::partyLabel($row, prefixed: true) : null;
        }

        foreach ($types as $type) {
            $row = self::accountQuery($branch, $type, $currency)->where('id', (int) $value)->first();
            if ($row !== null) {
                return self::accountLabel($row);
            }
        }

        return null;
    }

    /** One legacy account <option> text. */
    public static function accountLabel(object|int|string|null $account): string
    {
        $row = is_object($account) ? $account : DB::table('tbl_account')->where('id', (int) $account)->first();
        if (! $row) {
            return '';
        }

        $typeacc = accounttypename($row->type);
        $path = ($row->type == $row->parentcategory)
            ? $typeacc.' > '.AccountCodes::label($row->code ?? null, $row->name)
            : $typeacc.' > '.fetchsubaccountname($row->parentcategory).' > '.AccountCodes::label($row->code ?? null, $row->name);

        return $path.' ('.number_format((float) fetchaccountbal($row->id)[1], 2).' '.fetchcurrencyabb($row->currency).')';
    }

    /**
     * fetchselectparty($branch, 0, $currency, $partytext, $partybal) restricted to a search term
     * (the legacy select listed every party; the panel searches instead).
     * $prefixed => keys "P-<id>" and "Party > " labels; $withBalance => "(balance ABB)" instead of "(ABB)".
     */
    public static function partySearch(string $search, int|string|null $branch, int|string|null $currency = 0, bool $withBalance = false, bool $prefixed = false, int $limit = 50): array
    {
        $query = DB::table('tbl_party');
        Legacy::scope($query, 'branch', $branch);
        Legacy::scope($query, 'currency', $currency);

        $search = trim($search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('party_name', 'like', '%'.$search.'%')
                    ->orWhere('contact_number', 'like', '%'.$search.'%')
                    ->orWhere('id', $search);
            });
        }

        $out = [];
        foreach ($query->orderBy('party_name')->limit($limit)->get() as $row) {
            $out[($prefixed ? 'P-' : '').$row->id] = self::partyLabel($row, $withBalance, $prefixed);
        }

        return $out;
    }

    /** One legacy party <option> text. */
    public static function partyLabel(object|int|string|null $party, bool $withBalance = false, bool $prefixed = false): ?string
    {
        $row = is_object($party) ? $party : DB::table('tbl_party')->where('id', (int) $party)->first();
        if (! $row) {
            return null;
        }

        $label = ($prefixed ? 'Party > ' : '').$row->party_name.' '.$row->contact_number;
        if ($withBalance) {
            $label .= ' ('.number_format((float) fetchpartbal($row->id)[2], (int) cfg('amount_accuracy')).' '.fetchcurrencyabb($row->currency).')';
        } else {
            $label .= ' ('.fetchcurrencyabb($row->currency).')';
        }

        return $label;
    }
}
