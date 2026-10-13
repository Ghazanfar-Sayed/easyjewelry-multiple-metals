<?php

namespace App\Filament\Resources\Salesmen\Pages;

use App\Filament\Resources\Salesmen\SalesmanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSalesmen extends ListRecords
{
    protected static string $resource = SalesmanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add Salesman'),
        ];
    }
}
