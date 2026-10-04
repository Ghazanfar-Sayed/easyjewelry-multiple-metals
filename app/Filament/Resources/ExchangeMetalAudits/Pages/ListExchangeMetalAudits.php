<?php

namespace App\Filament\Resources\ExchangeMetalAudits\Pages;

use App\Filament\Resources\ExchangeMetalAudits\ExchangeMetalAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListExchangeMetalAudits extends ListRecords
{
    protected static string $resource = ExchangeMetalAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
