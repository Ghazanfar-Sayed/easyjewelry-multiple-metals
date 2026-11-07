<?php

namespace App\Filament\Resources\VatCodes\Pages;

use App\Filament\Resources\VatCodes\VatCodeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVatCode extends CreateRecord
{
    protected static string $resource = VatCodeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
