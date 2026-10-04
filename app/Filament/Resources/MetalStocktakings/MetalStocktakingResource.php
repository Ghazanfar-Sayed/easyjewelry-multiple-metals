<?php

namespace App\Filament\Resources\MetalStocktakings;

use App\Filament\Resources\MetalStocktakings\Pages\CreateMetalStocktaking;
use App\Filament\Resources\MetalStocktakings\Pages\EditMetalStocktaking;
use App\Filament\Resources\MetalStocktakings\Pages\ListMetalStocktakings;
use App\Filament\Resources\MetalStocktakings\Pages\ViewMetalStocktaking;
use App\Filament\Resources\MetalStocktakings\Schemas\MetalStocktakingForm;
use App\Filament\Resources\MetalStocktakings\Tables\MetalStocktakingsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\MetalStocktaking;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewstocktakings.php ("Metal Stocktakings > View Stocktakings"),
 * newstocktaking.php (create) and editstocktaking.php (edit).
 */
class MetalStocktakingResource extends Resource
{
    use HasPermissions;

    /** Role permissions metal_stocktaking.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'metal_stocktaking';

    protected static ?string $model = MetalStocktaking::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Stocktakings';

    protected static ?string $modelLabel = 'stocktaking';

    protected static ?string $pluralModelLabel = 'Metal Stocktakings';

    protected static ?string $navigationLabel = 'View Stocktakings';

    protected static ?int $navigationSort = 2;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewstocktakings.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewstocktakings');
    }

    public static function form(Schema $schema): Schema
    {
        return MetalStocktakingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MetalStocktakingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMetalStocktakings::route('/'),
            'create' => CreateMetalStocktaking::route('/create'),
            'view' => ViewMetalStocktaking::route('/{record}'),
            'edit' => EditMetalStocktaking::route('/{record}/edit'),
        ];
    }
}
