<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Locations\Tables\LocationsTable;
use App\Filament\Support\GuardsEditConflict;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLocation extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = LocationResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['weight'] = (float) ($data['weight'] ?? 0);

        return $data;
    }

    /** The legacy modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn ($record) => LocationsTable::inUse($record))
                ->tooltip(fn ($record) => LocationsTable::inUse($record) ? 'Location holds barcodes and cannot be deleted' : null),
        ];
    }
}
