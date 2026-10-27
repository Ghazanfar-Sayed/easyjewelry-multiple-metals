<?php

namespace App\Filament\Resources\MetalTypes\Pages;

use App\Filament\Resources\MetalTypes\MetalTypeResource;
use App\Filament\Resources\MetalTypes\Schemas\MetalTypeForm;
use Filament\Resources\Pages\CreateRecord;

class CreateMetalType extends CreateRecord
{
    protected static string $resource = MetalTypeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return MetalTypeForm::stamp($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
