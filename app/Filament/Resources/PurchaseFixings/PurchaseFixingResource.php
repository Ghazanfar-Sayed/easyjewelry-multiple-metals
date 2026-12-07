<?php

namespace App\Filament\Resources\PurchaseFixings;

use App\Filament\Resources\PurchaseFixings\Pages\CreatePurchaseFixing;
use App\Filament\Resources\PurchaseFixings\Pages\EditPurchaseFixing;
use App\Filament\Resources\PurchaseFixings\Pages\ListPurchaseFixings;
use App\Filament\Resources\PurchaseFixings\Pages\ViewPurchaseFixing;
use App\Filament\Resources\PurchaseFixings\Schemas\PurchaseFixingForm;
use App\Filament\Resources\PurchaseFixings\Tables\PurchaseFixingsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\PurchaseFixing;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament Purchase Fixing voucher (new, WinGold Next inspired; no legacy file): the panel
 * counterpart of the Classic /purchasefixing + /viewpurchasefixings pages.
 */
class PurchaseFixingResource extends Resource
{
    use HasPermissions;

    /** Role permissions purchase_fixing.view / .create / .edit / .delete / .print (App\Support\Permissions). */
    protected static string $permission = 'purchase_fixing';

    protected static ?string $model = PurchaseFixing::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Fixings';

    protected static ?string $modelLabel = 'fixing & premium';

    protected static ?string $pluralModelLabel = 'Fixings & Premium';

    protected static ?string $navigationLabel = 'View Fixings & Premium';

    protected static ?int $navigationSort = 2;

    /** Same rule as the Classic sidebar: admins, or roles whose allowedurls include viewpurchasefixings.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewpurchasefixings');
    }

    public static function form(Schema $schema): Schema
    {
        return PurchaseFixingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseFixingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseFixings::route('/'),
            'create' => CreatePurchaseFixing::route('/create'),
            'view' => ViewPurchaseFixing::route('/{record}'),
            'edit' => EditPurchaseFixing::route('/{record}/edit'),
        ];
    }
}
