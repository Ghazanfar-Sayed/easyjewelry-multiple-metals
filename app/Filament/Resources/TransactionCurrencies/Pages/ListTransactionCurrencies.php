<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Support\Legacy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTransactionCurrencies extends ListRecords
{
    protected static string $resource = TransactionCurrencyResource::class;

    /** The legacy card-header "Enter Transaction" button (entertransactionc.php?branch=). */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enter Transaction')->color('warning')
                ->url(fn () => TransactionCurrencyResource::getUrl('create', ['branch' => Legacy::branch()])),
        ];
    }
}
