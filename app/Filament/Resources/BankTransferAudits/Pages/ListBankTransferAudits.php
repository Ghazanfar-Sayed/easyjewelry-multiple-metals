<?php

namespace App\Filament\Resources\BankTransferAudits\Pages;

use App\Filament\Resources\BankTransferAudits\BankTransferAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListBankTransferAudits extends ListRecords
{
    protected static string $resource = BankTransferAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
