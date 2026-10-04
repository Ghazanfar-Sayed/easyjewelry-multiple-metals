<?php

namespace App\Filament\Resources\OpeningAudits\Pages;

use App\Filament\Resources\OpeningAudits\OpeningAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListOpeningAudits extends ListRecords
{
    protected static string $resource = OpeningAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
