<?php

namespace App\Filament\Resources\Barcodes;

use App\Filament\Resources\Barcodes\Pages\ListBarcodes;
use App\Filament\Resources\Barcodes\Tables\BarcodesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\ItemBarcode;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewbarcodes.php (ViewbarcodesController) — the
 * "Metal Barcodes" sidebar entry. A list-only resource: the legacy page had no
 * create/edit form, barcodes are produced by the bill / exchange / opening /
 * sales-return entry pages and edited on the "Print batch" page
 * (barcodeitemsshow.php → App\Filament\Pages\Barcodes\PrintBatch).
 */
class BarcodeResource extends Resource
{
    use HasPermissions;

    /** Role permissions barcode.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'barcode';

    protected static ?string $model = ItemBarcode::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Barcodes';

    protected static ?string $modelLabel = 'barcode';

    protected static ?string $pluralModelLabel = 'Metal Barcodes';

    protected static ?string $navigationLabel = 'Metal Barcodes';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'barcodes';

    protected static ?string $recordTitleAttribute = 'barcode';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewbarcodes');
    }

    public static function table(Table $table): Table
    {
        return BarcodesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBarcodes::route('/'),
        ];
    }
}
