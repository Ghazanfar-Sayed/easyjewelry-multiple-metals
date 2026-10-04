<?php

namespace App\Filament\Resources\ExchangeMetals;

use App\Filament\Resources\ExchangeMetals\Pages\CreateExchangeMetal;
use App\Filament\Resources\ExchangeMetals\Pages\EditExchangeMetal;
use App\Filament\Resources\ExchangeMetals\Pages\ListExchangeMetals;
use App\Filament\Resources\ExchangeMetals\Pages\ViewExchangeMetal;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Resources\ExchangeMetals\Tables\ExchangeMetalsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\ExchangeMetal;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewexchangesem.php ("Metal Exchanges > View Exchanges"),
 * exchangemetal.php (create) and editexchangemetal.php (edit).
 */
class ExchangeMetalResource extends Resource
{
    use HasPermissions;

    /** Role permissions exchange_metal.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'exchange_metal';

    protected static ?string $model = ExchangeMetal::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Exchanges';

    protected static ?string $modelLabel = 'exchange';

    protected static ?string $pluralModelLabel = 'Metal Exchanges';

    protected static ?string $navigationLabel = 'View Exchanges';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewexchangesem.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewexchangesem');
    }

    public static function form(Schema $schema): Schema
    {
        return ExchangeMetalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExchangeMetalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExchangeMetals::route('/'),
            'create' => CreateExchangeMetal::route('/create'),
            'view' => ViewExchangeMetal::route('/{record}'),
            'edit' => EditExchangeMetal::route('/{record}/edit'),
        ];
    }
}
