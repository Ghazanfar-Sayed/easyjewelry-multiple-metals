<?php

namespace App\Filament\Resources\Salesmen\Pages;

use App\Filament\Resources\Salesmen\SalesmanResource;
use App\Filament\Support\GuardsEditConflict;
use Filament\Resources\Pages\EditRecord;

class EditSalesman extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = SalesmanResource::class;

    /** The classic modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            SalesmanResource::deleteOrDeactivateAction(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['branch'] = (int) $data['branch'];
        $data['active'] = ! empty($data['active']) ? 1 : 0;

        return $data;
    }
}
