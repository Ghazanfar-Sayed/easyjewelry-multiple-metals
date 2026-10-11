<?php

namespace App\Filament\Resources\PartyTypes\Pages;

use App\Filament\Resources\PartyTypes\PartyTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPartyTypes extends ListRecords
{
    protected static string $resource = PartyTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add Party Type'),
        ];
    }
}
