<?php

namespace App\Filament\Resources\Barcodes;

use App\Filament\Resources\Barcodes\Pages\ListBarcodes;
use App\Filament\Resources\Barcodes\Pages\ListUnavailableBarcodes;
use App\Filament\Resources\Barcodes\Tables\BarcodesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\ItemBarcode;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Filament replacement for viewbarcodes.php (ViewbarcodesController) — the
 * "Metal Barcodes" sidebar entry. A list-only resource: the legacy page had no
 * create/edit form, barcodes are produced by the bill / exchange / opening /
 * sales-return entry pages and edited on the "Print batch" page
 * (barcodeitemsshow.php → App\Filament\Pages\Barcodes\PrintBatch).
 *
 * Available (?type=0) and unavailable (?type=1) barcodes are two separate pages, each
 * querying only its own rows: "index" and "unavailable".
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

    protected static ?string $navigationLabel = 'Available Barcodes';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'barcodes';

    protected static ?string $recordTitleAttribute = 'barcode';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewbarcodes');
    }

    /** The sidebar entry of each page (the default one would also light up on the unavailable page). */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make('Available Barcodes')
                ->group(static::getNavigationGroup())
                ->sort(1)
                ->url(fn () => static::getUrl('index'))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(ListBarcodes::getRouteName())),
            NavigationItem::make('Unavailable Barcodes')
                ->group(static::getNavigationGroup())
                ->sort(2)
                ->url(fn () => static::getUrl('unavailable'))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(ListUnavailableBarcodes::getRouteName())),
        ];
    }

    public static function table(Table $table): Table
    {
        $livewire = $table->getLivewire();

        return BarcodesTable::configure($table, $livewire instanceof ListBarcodes ? $livewire::AVAILABLE : 0);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBarcodes::route('/'),
            'unavailable' => ListUnavailableBarcodes::route('/unavailable'),
        ];
    }
}
