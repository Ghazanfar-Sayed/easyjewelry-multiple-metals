<?php

namespace App\Filament\Resources\TransactionCurrencyAudits\Pages;

use App\Filament\Resources\TransactionCurrencyAudits\TransactionCurrencyAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListTransactionCurrencyAudits extends ListRecords
{
    protected static string $resource = TransactionCurrencyAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
