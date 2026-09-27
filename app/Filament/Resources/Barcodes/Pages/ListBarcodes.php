<?php

namespace App\Filament\Resources\Barcodes\Pages;

use App\Filament\Resources\Barcodes\BarcodeResource;
use Filament\Resources\Pages\ListRecords;

/**
 * "Metal Barcodes" list page (legacy viewbarcodes.php).
 *
 * The legacy query string is accepted as-is so the classic links keep working:
 * ?id=<item> becomes the Item filter and ?type=1 the "Unavailable" availability
 * filter (Filament's own shape is ?filters[item_id][value]=…).
 */
class ListBarcodes extends ListRecords
{
    protected static string $resource = BarcodeResource::class;

    public function mount(): void
    {
        // Livewire has already hydrated #[Url(as: 'filters')] at this point; only
        // translate the legacy parameters when no Filament filter state was given.
        if (blank($this->tableFilters)) {
            $filters = [];

            $id = (int) request()->query('id', 0);
            if ($id !== 0) {
                $filters['item_id'] = ['value' => $id];
            }

            // ?type= 0 = available (the legacy default), anything else = unavailable
            if (request()->query('type') !== null) {
                $filters['availability'] = ['value' => ((int) request()->query('type') === 0) ? 0 : 1];
            }

            if ($filters !== []) {
                $this->tableFilters = $filters;
            }
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
