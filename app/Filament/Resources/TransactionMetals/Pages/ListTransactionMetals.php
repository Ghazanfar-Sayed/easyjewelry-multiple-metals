<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Support\MetalTransactionKind;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTransactionMetals extends ListRecords
{
    protected static string $resource = TransactionMetalResource::class;

    /** The legacy card-header "Enter Transaction" button (entertransactionm.php?branch=), plus its P2P preset. */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make('createP2p')->label('Enter P2P Transaction')->color('info')
                ->url(fn () => TransactionMetalResource::createUrl(MetalTransactionKind::P2P)),
            CreateAction::make()->label('Enter Transaction')->color('warning')
                ->url(fn () => TransactionMetalResource::createUrl()),
        ];
    }
}
