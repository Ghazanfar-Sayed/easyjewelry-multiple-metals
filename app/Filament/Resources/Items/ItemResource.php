<?php

namespace App\Filament\Resources\Items;

use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\Items\Pages\EditItem;
use App\Filament\Resources\Items\Pages\ListItems;
use App\Filament\Resources\Items\Schemas\ItemForm;
use App\Filament\Resources\Items\Tables\ItemsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Item;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewitems.php + modals/modaladditem.php + modaledititem.php.
 */
class ItemResource extends Resource
{
    use HasPermissions;

    /** Role permissions item.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'item';

    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Items';

    protected static ?string $modelLabel = 'item';

    protected static ?string $pluralModelLabel = 'Metal Items';

    protected static ?string $navigationLabel = 'View Items';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'item_code';

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewitems.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewitems');
    }

    public static function form(Schema $schema): Schema
    {
        return ItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListItems::route('/'),
            'create' => CreateItem::route('/create'),
            'edit' => EditItem::route('/{record}/edit'),
        ];
    }
}
