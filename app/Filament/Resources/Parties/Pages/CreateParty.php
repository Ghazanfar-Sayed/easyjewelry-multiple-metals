<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\PartyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateParty extends CreateRecord
{
    protected static string $resource = PartyResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy insert: every column posted as-is ('' when empty), codes stay integers. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = PartyResource::nullsToEmptyStrings($data);
        $data['type'] = (int) $data['type'];
        $data['currency'] = (int) $data['currency'];
        $data['branch'] = (int) $data['branch'];

        return $data;
    }
}
