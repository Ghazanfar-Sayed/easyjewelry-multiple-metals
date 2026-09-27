<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /** The legacy card-header "Enter Order" button. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Order')->color('warning'),
        ];
    }
}
