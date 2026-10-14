<?php

namespace App\Filament\Resources\LocationChangeAudits\Pages;

use App\Filament\Resources\LocationChangeAudits\LocationChangeAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListLocationChangeAudits extends ListRecords
{
    protected static string $resource = LocationChangeAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
