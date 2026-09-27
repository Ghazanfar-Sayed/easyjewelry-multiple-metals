<?php

namespace App\Filament\Resources\SubAccounts\Pages;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSubAccounts extends ListRecords
{
    protected static string $resource = SubAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add Sub Account'),
        ];
    }
}
