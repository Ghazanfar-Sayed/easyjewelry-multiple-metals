<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use Filament\Resources\Pages\ListRecords;

class ListTransactionCurrencies extends ListRecords
{
    protected static string $resource = TransactionCurrencyResource::class;

    /** The legacy card-header "Enter Transaction" button (entertransactionc.php), as a modal. */
    protected function getHeaderActions(): array
    {
        return [
            TransactionCurrencyActions::create(),
        ];
    }
}
