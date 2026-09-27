<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTransactionMetals extends ListRecords
{
    protected static string $resource = TransactionMetalResource::class;

    /** The legacy card-header "Enter Transaction" button (entertransactionm.php?branch=). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Transaction')->color('warning')
                ->url(fn () => TransactionMetalResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}
