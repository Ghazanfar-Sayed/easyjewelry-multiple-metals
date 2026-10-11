<?php

namespace App\Filament\Resources\PurchaseReturns;

use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ListPurchaseReturns;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Resources\PurchaseReturns\Tables\PurchaseReturnsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\PurchaseReturn;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewpurchasereturns.php ("Metal Purchase Return > View Purchase Returns"),
 * enterpurchasereturn.php (Create page) and editpurchasereturn.php (Edit page).
 */
class PurchaseReturnResource extends Resource
{
    use HasPermissions;

    /** Role permissions purchase_return.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'purchase_return';

    protected static ?string $model = PurchaseReturn::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Purchase Return Debit Notes';

    protected static ?string $modelLabel = 'purchase return debit note';

    protected static ?string $pluralModelLabel = 'Purchase Return Debit Notes';

    protected static ?string $navigationLabel = 'View Purchase Return Debit Notes';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewpurchasereturns.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewpurchasereturns');
    }

    public static function form(Schema $schema): Schema
    {
        return PurchaseReturnForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseReturnsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseReturns::route('/'),
            'create' => CreatePurchaseReturn::route('/create'),
            'view' => ViewPurchaseReturn::route('/{record}'),
            'edit' => EditPurchaseReturn::route('/{record}/edit'),
        ];
    }
}
