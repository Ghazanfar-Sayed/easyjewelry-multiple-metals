<?php

namespace App\Filament\Resources\Locations;

use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Locations\Pages\EditLocation;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Locations\Schemas\LocationForm;
use App\Filament\Resources\Locations\Tables\LocationsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Location;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewlocations.php + modals/modaladdlocation.php + modaleditlocation.php.
 */
class LocationResource extends Resource
{
    use HasPermissions;

    /** Role permissions location.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'location';

    protected static ?string $model = Location::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Inventory Locations';

    protected static ?string $modelLabel = 'location';

    protected static ?string $pluralModelLabel = 'Locations';

    protected static ?string $navigationLabel = 'View Locations';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewlocations');
    }

    public static function form(Schema $schema): Schema
    {
        return LocationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'create' => CreateLocation::route('/create'),
            'edit' => EditLocation::route('/{record}/edit'),
        ];
    }
}
