<?php

namespace App\Filament\Resources\Salesmen\Pages;

use App\Filament\Resources\Salesmen\SalesmanResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSalesman extends CreateRecord
{
    protected static string $resource = SalesmanResource::class;

    /** The classic modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['branch'] = (int) $data['branch'];
        $data['active'] = ! empty($data['active']) ? 1 : 0;

        return $data;
    }
}
