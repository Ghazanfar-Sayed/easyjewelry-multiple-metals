<?php

namespace App\Filament\Resources\AccountOpeningAudits\Pages;

use App\Filament\Resources\AccountOpeningAudits\AccountOpeningAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListAccountOpeningAudits extends ListRecords
{
    protected static string $resource = AccountOpeningAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
