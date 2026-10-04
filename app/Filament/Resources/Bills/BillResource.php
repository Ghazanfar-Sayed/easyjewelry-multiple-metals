<?php

namespace App\Filament\Resources\Bills;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\EditBillWholesale;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Pages\ViewBillWholesale;
use App\Filament\Resources\Bills\Tables\BillsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Bill;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewbills.php ("Metal Purchases > View Bills") plus the
 * entry forms enterbill.php / enterbillwholesale.php / editbill.php / editbillwholesale.php
 * (Pages/CreateBill, CreateBillWholesale, EditBill, EditBillWholesale; form in Schemas/BillForm,
 * writes in Support/BillWriter, formulas in App\Filament\Support\BillMath).
 */
class BillResource extends Resource
{
    use HasPermissions;

    /** Role permissions bill.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'bill';

    protected static ?string $model = Bill::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Purchases';

    protected static ?string $modelLabel = 'bill';

    protected static ?string $pluralModelLabel = 'Metal Purchases';

    protected static ?string $navigationLabel = 'View Bills';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewbills.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewbills');
    }

    public static function table(Table $table): Table
    {
        return BillsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBills::route('/'),
            'create' => CreateBill::route('/create'),
            'create-wholesale' => CreateBillWholesale::route('/create-wholesale'),
            'view' => ViewBill::route('/{record}'),
            'view-wholesale' => ViewBillWholesale::route('/{record}/wholesale'),
            'edit' => EditBill::route('/{record}/edit'),
            'edit-wholesale' => EditBillWholesale::route('/{record}/edit-wholesale'),
        ];
    }
}
