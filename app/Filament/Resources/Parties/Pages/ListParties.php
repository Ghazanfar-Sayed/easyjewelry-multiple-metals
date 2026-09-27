<?php

namespace App\Filament\Resources\Parties\Pages;

use App\Filament\Resources\Parties\PartyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListParties extends ListRecords
{
    protected static string $resource = PartyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // legacy "Add Party" button; salesmen (role 2) could not edit/delete
            // but the add modal was open to them as well.
            CreateAction::make()->label('Add Party'),
        ];
    }
}
