<?php

namespace App\Filament\Resources\SubAccounts;

use App\Filament\Resources\SubAccounts\Pages\CreateSubAccount;
use App\Filament\Resources\SubAccounts\Pages\EditSubAccount;
use App\Filament\Resources\SubAccounts\Pages\ListSubAccounts;
use App\Filament\Resources\SubAccounts\Schemas\SubAccountForm;
use App\Filament\Resources\SubAccounts\Tables\SubAccountsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Account;
use App\Models\SubAccount;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for modals/modaladdsubaccount.php (tbl_subaccount:
 * name + type). Sub accounts are the optional parent category of an
 * account (tbl_account.parentcategory).
 */
class SubAccountResource extends Resource
{
    use HasPermissions;

    /** Role permissions account.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'account';

    protected static ?string $model = SubAccount::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?string $modelLabel = 'detail type'; // tbl_subaccount: the QuickBooks "Detail Type" of an account

    protected static ?string $pluralModelLabel = 'Detail Types';

    protected static ?string $navigationLabel = 'Detail Types';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    /** Type codes offered by the legacy add sub account modal (no 3 = Sales Income). */
    public const TYPE_OPTION_CODES = [Account::BANK, Account::CASH, 2, 4, 5, 6, 7, 8, 9, 10];

    /** The legacy modal lived on the accounts page, so the same permission applies. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewaccounts');
    }

    public static function form(Schema $schema): Schema
    {
        return SubAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SubAccountsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubAccounts::route('/'),
            'create' => CreateSubAccount::route('/create'),
            'edit' => EditSubAccount::route('/{record}/edit'),
        ];
    }

    /** code => accounttypename(); the record's own code is kept even when the modal did not offer it. */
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
}
