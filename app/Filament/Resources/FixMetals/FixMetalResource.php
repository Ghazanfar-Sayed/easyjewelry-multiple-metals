<?php

namespace App\Filament\Resources\FixMetals;

use App\Filament\Resources\FixMetals\Pages\CreateFixMetal;
use App\Filament\Resources\FixMetals\Pages\EditFixMetal;
use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Resources\FixMetals\Tables\FixMetalsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\FixMetal;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewfixings.php ("Metal Fixings > View Fixings"),
 * fixmetal.php and editfixing.php.
 */
class FixMetalResource extends Resource
{
    use HasPermissions;

    /** Role permissions fix_metal.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'fix_metal';

    protected static ?string $model = FixMetal::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Fixings';

    protected static ?string $modelLabel = 'fixing';

    protected static ?string $pluralModelLabel = 'Metal Fixings';

    protected static ?string $navigationLabel = 'View Fixings';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewfixings.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewfixings');
    }

    public static function form(Schema $schema): Schema
    {
        return FixMetalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FixMetalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFixMetals::route('/'),
            'create' => CreateFixMetal::route('/create'),
            'view' => ViewFixMetal::route('/{record}'),
            'edit' => EditFixMetal::route('/{record}/edit'),
        ];
    }
}
