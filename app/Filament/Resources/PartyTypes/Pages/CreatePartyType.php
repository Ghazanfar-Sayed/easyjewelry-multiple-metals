<?php

namespace App\Filament\Resources\PartyTypes\Pages;

use App\Filament\Resources\PartyTypes\PartyTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePartyType extends CreateRecord
{
    protected static string $resource = PartyTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
