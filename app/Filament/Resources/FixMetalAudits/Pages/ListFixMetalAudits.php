<?php

namespace App\Filament\Resources\FixMetalAudits\Pages;

use App\Filament\Resources\FixMetalAudits\FixMetalAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListFixMetalAudits extends ListRecords
{
    protected static string $resource = FixMetalAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
