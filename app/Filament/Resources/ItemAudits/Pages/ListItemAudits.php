<?php

namespace App\Filament\Resources\ItemAudits\Pages;

use App\Filament\Resources\ItemAudits\ItemAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListItemAudits extends ListRecords
{
    protected static string $resource = ItemAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
