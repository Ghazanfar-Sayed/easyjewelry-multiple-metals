<?php

namespace App\Filament\Resources\MetalTypes\Pages;

use App\Filament\Resources\MetalTypes\MetalTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMetalTypes extends ListRecords
{
    protected static string $resource = MetalTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
