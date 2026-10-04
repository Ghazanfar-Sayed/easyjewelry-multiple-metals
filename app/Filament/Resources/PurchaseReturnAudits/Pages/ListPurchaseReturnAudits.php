<?php

namespace App\Filament\Resources\PurchaseReturnAudits\Pages;

use App\Filament\Resources\PurchaseReturnAudits\PurchaseReturnAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseReturnAudits extends ListRecords
{
    protected static string $resource = PurchaseReturnAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
