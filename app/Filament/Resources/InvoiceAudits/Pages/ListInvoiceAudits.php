<?php

namespace App\Filament\Resources\InvoiceAudits\Pages;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListInvoiceAudits extends ListRecords
{
    protected static string $resource = InvoiceAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
