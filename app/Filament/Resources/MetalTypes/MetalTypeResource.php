<?php

namespace App\Filament\Resources\MetalTypes;

use App\Filament\Resources\MetalTypes\Pages\CreateMetalType;
use App\Filament\Resources\MetalTypes\Pages\EditMetalType;
use App\Filament\Resources\MetalTypes\Pages\ListMetalTypes;
use App\Filament\Resources\MetalTypes\Schemas\MetalTypeForm;
use App\Filament\Resources\MetalTypes\Tables\MetalTypesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\MetalType;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Metal types (classic viewmetaltypes + modals/modaladdmetaltype / modaleditmetaltype, new, no legacy
 * file): the metals the shop trades (App\Support\Metal). Every item has one, every branch one or more.
 */
class MetalTypeResource extends Resource
{
    use HasPermissions;

    /** Role permissions metal_type.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'metal_type';

    protected static ?string $model = MetalType::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $modelLabel = 'metal type';

    protected static ?string $pluralModelLabel = 'Metal Types';

    protected static ?string $navigationLabel = 'Metal Types';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewmetaltypes');
    }

    public static function form(Schema $schema): Schema
    {
        return MetalTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MetalTypesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMetalTypes::route('/'),
            'create' => CreateMetalType::route('/create'),
            'edit' => EditMetalType::route('/{record}/edit'),
        ];
    }
}
