<?php

namespace App\Filament\Resources\Accounts;

use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Accounts\Schemas\AccountForm;
use App\Filament\Resources\Accounts\Tables\AccountsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Account;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for viewaccounts.php + modals/modaladdaccount.php,
 * modaleditaccount.php and modaleditaccountopening.php.
 */
class AccountResource extends Resource
{
    use HasPermissions;

    /** Role permissions account.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'account';

    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?string $modelLabel = 'account';

    protected static ?string $pluralModelLabel = 'Accounts';

    protected static ?string $navigationLabel = 'View Accounts';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /** Type codes offered by the legacy add/edit modals (3 = Sales Income and 11 = Shareholders' Equity are system-only). */
    public const TYPE_OPTION_CODES = [1, 2, 4, 5, 6, 7, 8, 9, 10];

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewaccounts.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewaccounts');
    }

    public static function form(Schema $schema): Schema
    {
        return AccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AccountsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccounts::route('/'),
            'create' => CreateAccount::route('/create'),
            'edit' => EditAccount::route('/{record}/edit'),
        ];
    }

    /** code => accounttypename(), for every code 1..10. */
    public static function allTypeOptions(): array
    {
        $options = [];
        foreach (range(1, Account::SHAREHOLDERS) as $code) {
            $options[$code] = accounttypename($code);
        }

        return $options;
    }

    /** The codes the legacy modals offered, plus the record's own code when it is not among them. */
    public static function typeOptions(?int $current = null): array
    {
        $codes = self::TYPE_OPTION_CODES;
        if ($current && ! in_array($current, $codes, true)) {
            $codes[] = $current;
        }

        $options = [];
        foreach ($codes as $code) {
            $options[$code] = accounttypename($code);
        }

        return $options;
    }

    /** Every sub account (tbl_subaccount), the "Detail Type" of the form: id => "Type > name"; only one type's with $type. */
    public static function subAccountOptions(int|string|null $type = null): array
    {
        return DB::table('tbl_subaccount')->when($type, fn ($q) => $q->where('type', (int) $type))->orderBy('type')->orderBy('name')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->id => accounttypename($row->type).' > '.$row->name])
            ->all();
    }

    /** id => abbreviation, as fetchselectoption($pdo,"tbl_currency","id","currency_abbreviation"). */
    public static function currencyOptions(): array
    {
        return DB::table('tbl_currency')->orderBy('id')->pluck('currency_abbreviation', 'id')->all();
    }

    /** All branches for branch-0 users, otherwise only the user's own branch (legacy modal rule). */
    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** viewaccounts.php: "Type" or "Type > Detail type" when parentcategory is a tbl_subaccount id. */
    public static function typePath(Account $account): string
    {
        $path = accounttypename($account->type);
        if ((int) $account->type !== (int) $account->parentcategory) {
            $path .= ' > '.(string) fetchsubaccountname($account->parentcategory);
        }

        return $path;
    }

    /**
     * Legacy modal: the type select posted "type" or "type-subaccountid";
     * parentcategory is the sub account id, or the type itself when none.
     * An account under a sub account always takes the sub account's type.
     */
    public static function applyParentCategory(array $data): array
    {
        $sub = (int) ($data['subaccount'] ?? 0);
        $subType = Account::subAccountType($sub);
        $type = $subType ?? (int) ($data['type'] ?? 0);

        // QuickBooks "Is sub-account": the parent account, 0 for a top-level one (validated by the form)
        if (array_key_exists('is_subaccount', $data) || array_key_exists('parent_account', $data)) {
            $data['parent_account'] = ! empty($data['is_subaccount']) && $type !== Account::SHAREHOLDERS ? (int) ($data['parent_account'] ?? 0) : 0;
        }
        unset($data['subaccount'], $data['is_subaccount']);

        $data['type'] = $type;
        $data['parentcategory'] = $subType !== null ? $sub : $type;
        $data['currency'] = (int) ($data['currency'] ?? 0);
        $data['branch'] = (int) ($data['branch'] ?? 0);
        $data['description'] = (string) ($data['description'] ?? '');

        return $data;
    }
}
