<?php

namespace App\Filament\Resources\MetalRevaluationAudits\Pages;

use App\Filament\Resources\MetalRevaluationAudits\MetalRevaluationAuditResource;
use Filament\Resources\Pages\ListRecords;

class ListMetalRevaluationAudits extends ListRecords
{
    protected static string $resource = MetalRevaluationAuditResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
