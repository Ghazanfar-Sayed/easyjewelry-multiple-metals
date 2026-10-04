<?php

namespace App\Filament\Resources\BillAudits\Pages;

use App\Filament\Resources\BillAudits\BillAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListBillAudits extends ListRecords
{
    protected static string $resource = BillAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
