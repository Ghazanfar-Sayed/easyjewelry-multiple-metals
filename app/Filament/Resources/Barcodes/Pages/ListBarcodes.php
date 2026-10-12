<?php

namespace App\Filament\Resources\Barcodes\Pages;

use App\Filament\Resources\Barcodes\BarcodeResource;
use Filament\Resources\Pages\ListRecords;

/**
 * "Available Barcodes" list page (legacy viewbarcodes.php without ?type).
 *
 * The legacy query string is accepted as-is so the classic links keep working:
 * ?id=<item> becomes the Item filter and ?type=1 (anything but 0) sends the user to
 * the separate ListUnavailableBarcodes page (Filament's own shape is
 * ?filters[item_id][value]=…).
 */
class ListBarcodes extends ListRecords
{
    /** tbl_item_barcode.available listed by this page. */
    public const AVAILABLE = 0;

    protected static string $resource = BarcodeResource::class;

    protected static ?string $title = 'Available Barcodes';

    public function mount(): void
    {
        $type = request()->query('type');
        if (static::AVAILABLE === 0 && $type !== null && (int) $type !== 0) {
            $this->redirect(BarcodeResource::getUrl('unavailable', array_filter(['id' => request()->query('id')])));

            return;
        }

        // Livewire has already hydrated #[Url(as: 'filters')] at this point; only
        // translate the legacy parameter when no Filament filter state was given.
        $id = (int) request()->query('id', 0);
        if (blank($this->tableFilters) && $id !== 0) {
            $this->tableFilters = ['item_id' => ['value' => $id]];
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
