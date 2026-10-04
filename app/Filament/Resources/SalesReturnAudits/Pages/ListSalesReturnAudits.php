<?php

namespace App\Filament\Resources\SalesReturnAudits\Pages;

use App\Filament\Resources\SalesReturnAudits\SalesReturnAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListSalesReturnAudits extends ListRecords
{
    protected static string $resource = SalesReturnAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
