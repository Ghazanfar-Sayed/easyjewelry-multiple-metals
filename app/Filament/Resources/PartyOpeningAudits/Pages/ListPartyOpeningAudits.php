<?php

namespace App\Filament\Resources\PartyOpeningAudits\Pages;

use App\Filament\Resources\PartyOpeningAudits\PartyOpeningAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListPartyOpeningAudits extends ListRecords
{
    protected static string $resource = PartyOpeningAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
