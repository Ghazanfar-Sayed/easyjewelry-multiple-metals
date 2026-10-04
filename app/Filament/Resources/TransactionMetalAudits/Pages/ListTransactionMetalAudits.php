<?php

namespace App\Filament\Resources\TransactionMetalAudits\Pages;

use App\Filament\Resources\TransactionMetalAudits\TransactionMetalAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListTransactionMetalAudits extends ListRecords
{
    protected static string $resource = TransactionMetalAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
