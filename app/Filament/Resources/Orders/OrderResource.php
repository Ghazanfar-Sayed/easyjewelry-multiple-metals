<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Filament replacement for vieworders.php ("Orders > View Orders") plus the
 * enterorder.php / editorder.php entry pages ("Enter Order" / edit order).
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Orders';

    protected static ?string $modelLabel = 'order';

    protected static ?string $pluralModelLabel = 'Orders';

    protected static ?string $navigationLabel = 'View Orders';

    protected static ?int $navigationSort = 1;

    /** Legacy enterorder.php payment methods. */
    public const PAYMENT_METHODS = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire'];

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include vieworders.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vieworders');
    }

    /** The legacy "Enter Order" sidebar link / button required enterorder.php. */
    public static function canCreate(): bool
    {
        return LegacyAccess::allows('enterorder');
    }

    /** The legacy list showed Edit to everyone who could open the list. */
    public static function canEdit(Model $record): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/create'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }

    /**
     * includes/partybalance.php + ajax/ajaxgetpartybal.php: fetchpartbal() of the selected party
     * [name, metal balance, currency balance, currency id, currency abb, ...]. Cached per request:
     * the Placeholders re-evaluate on every Livewire render.
     */
    public static function partyBalance(int|string|null $party): ?array
    {
        static $cache = [];
        $party = (int) $party;
        if ($party <= 0) {
            return null;
        }

        return $cache[$party] ??= fetchpartbal($party);
    }
}
