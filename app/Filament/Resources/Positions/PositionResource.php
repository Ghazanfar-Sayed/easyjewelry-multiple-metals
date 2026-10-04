<?php

namespace App\Filament\Resources\Positions;

use App\Filament\Resources\Positions\Pages\ClosedPositions;
use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Filament\Resources\Positions\Tables\PositionsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Position;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Filament replacement for viewpositions.php + modals/modalopenposition.php +
 * modalcloseposition.php, and closedpositions.php (second page, own sidebar entry).
 */
class PositionResource extends Resource
{
    use HasPermissions;

    /** Role permissions position.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'position';

    protected static ?string $model = Position::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Trading';

    protected static ?string $modelLabel = 'position';

    protected static ?string $pluralModelLabel = 'Positions';

    protected static ?string $navigationLabel = 'View Positions';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewpositions');
    }

    public static function table(Table $table): Table
    {
        return PositionsTable::configure($table);
    }

    /** Both legacy sidebar entries: "View Positions" and "Closed Positions". */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        $items[] = NavigationItem::make('Closed Positions')
            ->group(static::getNavigationGroup())
            ->sort(2)
            ->url(fn () => static::getUrl('closed'))
            ->isActiveWhen(fn (): bool => original_request()->routeIs(ClosedPositions::getRouteName()))
            ->visible(fn () => LegacyAccess::allows('closedpositions'));

        return $items;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPositions::route('/'),
            'closed' => ClosedPositions::route('/closed'),
        ];
    }
}
