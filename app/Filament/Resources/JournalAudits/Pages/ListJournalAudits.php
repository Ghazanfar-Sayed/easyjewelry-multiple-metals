<?php

namespace App\Filament\Resources\JournalAudits\Pages;

use App\Filament\Resources\JournalAudits\JournalAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListJournalAudits extends ListRecords
{
    protected static string $resource = JournalAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
