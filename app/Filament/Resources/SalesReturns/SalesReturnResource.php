<?php

namespace App\Filament\Resources\SalesReturns;

use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\EditSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\ListSalesReturns;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Resources\SalesReturns\Tables\SalesReturnsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\SalesReturn;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewsalesreturns.php ("Metal Sales Return > View Sales Returns"),
 * entersalesreturn.php (Create page) and editsalesreturn.php (Edit page).
 */
class SalesReturnResource extends Resource
{
    use HasPermissions;

    /** Role permissions sales_return.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'sales_return';

    protected static ?string $model = SalesReturn::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Sales Return Credit Notes';

    protected static ?string $modelLabel = 'sales return credit note';

    protected static ?string $pluralModelLabel = 'Sales Return Credit Notes';

    protected static ?string $navigationLabel = 'View Sales Return Credit Notes';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewsalesreturns.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewsalesreturns');
    }

    public static function form(Schema $schema): Schema
    {
        return SalesReturnForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesReturnsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesReturns::route('/'),
            'create' => CreateSalesReturn::route('/create'),
            'view' => ViewSalesReturn::route('/{record}'),
            'edit' => EditSalesReturn::route('/{record}/edit'),
        ];
    }
}
