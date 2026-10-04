<?php

namespace App\Filament\Resources\Currencies;

use App\Filament\Resources\Currencies\Pages\CreateCurrency;
use App\Filament\Resources\Currencies\Pages\EditCurrency;
use App\Filament\Resources\Currencies\Pages\ListCurrencies;
use App\Filament\Resources\Currencies\Schemas\CurrencyForm;
use App\Filament\Resources\Currencies\Tables\CurrenciesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Currency;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for the "Currencies" sidebar entry
 * (modals/modaladdcurrency.php + modaleditcurrency.php).
 * The legacy viewcurrencies.php was really an invoice list, so the list here
 * shows the tbl_currency rows the modals maintain.
 */
class CurrencyResource extends Resource
{
    use HasPermissions;

    /** Role permissions currency.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'currency';

    protected static ?string $model = Currency::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $modelLabel = 'currency';

    protected static ?string $pluralModelLabel = 'Currencies';

    protected static ?string $navigationLabel = 'View Currencies';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'currency_abbreviation';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewcurrencies');
    }

    public static function form(Schema $schema): Schema
    {
        return CurrencyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CurrenciesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCurrencies::route('/'),
            'create' => CreateCurrency::route('/create'),
            'edit' => EditCurrency::route('/{record}/edit'),
        ];
    }
}
