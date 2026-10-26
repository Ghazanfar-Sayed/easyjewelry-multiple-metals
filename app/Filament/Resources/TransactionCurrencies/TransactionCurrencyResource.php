<?php

namespace App\Filament\Resources\TransactionCurrencies;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionCurrencies\Pages\ViewTransactionCurrency;
use App\Filament\Resources\TransactionCurrencies\Schemas\TransactionCurrencyForm;
use App\Filament\Resources\TransactionCurrencies\Tables\TransactionCurrenciesTable;
use App\Models\TransactionCurrency;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewtransactionsc.php ("Currency Transactions > View Transactions"),
 * entertransactionc.php and edittransactionc.php. Enter and Edit are modals of the list / view pages
 * (Actions\TransactionCurrencyActions), like "Open Position"; there is no create or edit page.
 */
class TransactionCurrencyResource extends Resource
{
    use HasPermissions;

    /** Role permissions transaction_currency.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'transaction_currency';

    protected static ?string $model = TransactionCurrency::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Currency Transactions';

    protected static ?string $modelLabel = 'transaction';

    protected static ?string $pluralModelLabel = 'Currency Transactions';

    protected static ?string $navigationLabel = 'View Transactions';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewtransactionsc.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewtransactionsc');
    }

    /** The view page with the Edit modal open (the legacy edittransactionc.php?id= links). */
    public static function editUrl(int|string $id): string
    {
        return static::getUrl('view', ['record' => $id, 'action' => 'edit']);
    }

    public static function form(Schema $schema): Schema
    {
        return TransactionCurrencyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TransactionCurrenciesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionCurrencies::route('/'),
            'view' => ViewTransactionCurrency::route('/{record}'),
        ];
    }
}
