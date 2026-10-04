<?php

namespace App\Filament\Resources\ChequeAudits\Pages;

use App\Filament\Resources\ChequeAudits\ChequeAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListChequeAudits extends ListRecords
{
    protected static string $resource = ChequeAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
