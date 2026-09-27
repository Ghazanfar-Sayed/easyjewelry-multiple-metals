<?php

namespace App\Filament\Resources\SubAccounts\Pages;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSubAccount extends CreateRecord
{
    protected static string $resource = SubAccountResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = (int) $data['type'];

        return $data;
    }
}
