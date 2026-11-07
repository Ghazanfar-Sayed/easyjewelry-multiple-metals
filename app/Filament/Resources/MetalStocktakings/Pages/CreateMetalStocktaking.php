<?php

namespace App\Filament\Resources\MetalStocktakings\Pages;

use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\MetalStocktakings\Schemas\MetalStocktakingForm;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

/**
 * newstocktaking.php "savenewstocktaking" (NewstocktakingController::store()).
 */
class CreateMetalStocktaking extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;

    protected static string $resource = MetalStocktakingResource::class;

    protected static ?string $title = 'New Stocktaking';

    /** tbl_item_barcode ids scanned as present. */
    public array $availableIds = [];

    /** tbl_item_barcode ids of the branch / location not scanned yet. */
    public array $missingIds = [];

    public function mount(): void
    {
        parent::mount();

        $branch = (int) ($this->data['branch'] ?? 0);
        $this->missingIds = $branch > 0 ? ExchangeMath::stocktakingBarcodeIds($branch, (int) ($this->data['location'] ?? 0)) : [];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branch = (int) ($data['branch'] ?? 0);
        if ($branch === 0 || (Legacy::branch() !== 0 && $branch !== Legacy::branch())) {
            Notification::make()->danger()->title('Please choose a branch.')->send();

            throw ValidationException::withMessages(['data.branch' => 'Please choose a branch.']);
        }

        return MetalStocktakingForm::storedColumns($data, $this->availableIds, $this->missingIds) + [
            'creator' => Legacy::userId(),
            'branch' => $branch,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
