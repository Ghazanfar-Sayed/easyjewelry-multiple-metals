<?php

namespace App\Filament\Resources\Fields;

use App\Filament\Resources\Fields\Pages\CreateField;
use App\Filament\Resources\Fields\Pages\EditField;
use App\Filament\Resources\Fields\Pages\ListFields;
use App\Filament\Resources\Fields\Schemas\FieldForm;
use App\Filament\Resources\Fields\Tables\FieldsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Field;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewfields.php + modals/modaladdfield.php + modaleditfield.php
 * (Shopify product fields grouped by jewellery category).
 */
class FieldResource extends Resource
{
    use HasPermissions;

    /** Role permissions field.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'field';

    protected static ?string $model = Field::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Shopify';

    protected static ?string $modelLabel = 'field';

    protected static ?string $pluralModelLabel = 'Fields';

    protected static ?string $navigationLabel = 'Fields';

    protected static ?int $navigationSort = 9;

    protected static ?string $recordTitleAttribute = 'name';

    /** Category codes from the legacy modal select (3 was never offered). */
    public const CATEGORIES = [
        1 => 'Set',
        2 => 'Necklace',
        4 => 'Bangle',
        5 => 'Pendant',
        6 => 'Earring',
        7 => 'Chain',
        8 => 'Ring',
        9 => 'Bracelet',
    ];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewfields');
    }

    public static function form(Schema $schema): Schema
    {
        return FieldForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FieldsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFields::route('/'),
            'create' => CreateField::route('/create'),
            'edit' => EditField::route('/{record}/edit'),
        ];
    }
}
