<?php

namespace App\Filament\Resources\IncomeAudits\Pages;

use App\Filament\Resources\IncomeAudits\IncomeAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListIncomeAudits extends ListRecords
{
    protected static string $resource = IncomeAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
