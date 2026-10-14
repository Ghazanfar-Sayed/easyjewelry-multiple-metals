<?php

namespace App\Filament\Resources\TransferMetalAudits\Pages;

use App\Filament\Resources\TransferMetalAudits\TransferMetalAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListTransferMetalAudits extends ListRecords
{
    protected static string $resource = TransferMetalAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
