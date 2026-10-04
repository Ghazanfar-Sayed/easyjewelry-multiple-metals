<?php

namespace App\Filament\Resources\Openings;

use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Filament\Resources\Openings\Pages\ListOpenings;
use App\Filament\Resources\Openings\Pages\ViewOpening;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Opening;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewopeningsm.php ("Openings > View Openings"),
 * openmetal.php (create) and editopening.php (edit).
 */
class OpeningResource extends Resource
{
    use HasPermissions;

    /** Role permissions opening.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'opening';

    protected static ?string $model = Opening::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $modelLabel = 'opening';

    protected static ?string $pluralModelLabel = 'Metal Openings';

    protected static ?string $navigationLabel = 'View Openings';

    protected static ?int $navigationSort = 3;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewopeningsm.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewopeningsm');
    }

    public static function form(Schema $schema): Schema
    {
        return OpeningForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpeningsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpenings::route('/'),
            'create' => CreateOpening::route('/create'),
            'view' => ViewOpening::route('/{record}'),
            'edit' => EditOpening::route('/{record}/edit'),
        ];
    }
}
