<?php

namespace App\Filament\Resources\SoldMetalFixings;

use App\Filament\Resources\SoldMetalFixings\Pages\ListSoldMetalFixings;
use App\Filament\Resources\SoldMetalFixings\Tables\SoldMetalFixingsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\SoldMetalFixing;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for salesfixings.php ("Metal Fixings > Sales Fixings")
 * + modals/modalsalesfixing.php (Enter Fixing -> tbl_sold_metal_fixing).
 */
// Sales Fixing switched off 2026-12-05 (user request):
// "abstract" keeps the panel's discoverResources()/discoverPages() from registering this class
// (Filament skips abstract classes), so its URL is a 404 and it has no nav item. Remove "abstract" to bring it back.
abstract class SoldMetalFixingResource extends Resource
{
    use HasPermissions;

    /** Role permissions sold_metal_fixing.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'sold_metal_fixing';

    protected static ?string $model = SoldMetalFixing::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Fixings';

    protected static ?string $modelLabel = 'sales fixing';

    protected static ?string $pluralModelLabel = 'Sales Fixings';

    protected static ?string $navigationLabel = 'Sales Fixings';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('salesfixings');
    }

    public static function table(Table $table): Table
    {
        return SoldMetalFixingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSoldMetalFixings::route('/'),
        ];
    }
}
