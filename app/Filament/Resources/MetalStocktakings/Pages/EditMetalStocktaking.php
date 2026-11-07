<?php

namespace App\Filament\Resources\MetalStocktakings\Pages;

use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\MetalStocktakings\Schemas\MetalStocktakingForm;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Support\Legacy;
use Filament\Resources\Pages\EditRecord;

/**
 * editstocktaking.php "saveeditstocktaking" (EditstocktakingController::store()): the stored
 * available / missing lists are shown, further scans move barcodes to "available", save rewrites
 * the lists and totals.
 */
class EditMetalStocktaking extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'metal_stocktaking';

    protected static string $resource = MetalStocktakingResource::class;

    protected static ?string $title = 'Edit Stocktaking';

    public array $availableIds = [];

    public array $missingIds = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // validatepermission(): a branch user cannot open another branch's stocktaking.
        if (Legacy::branch() !== 0 && (int) $this->getRecord()->branch !== Legacy::branch()) {
            $this->redirect($this->getResource()::getUrl('index'));
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->availableIds = ExchangeMath::idsFromList($data['availableitems'] ?? '');
        $this->missingIds = ExchangeMath::idsFromList($data['missingitems'] ?? '');

        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MetalStocktakingForm::storedColumns($data, $this->availableIds, $this->missingIds);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
