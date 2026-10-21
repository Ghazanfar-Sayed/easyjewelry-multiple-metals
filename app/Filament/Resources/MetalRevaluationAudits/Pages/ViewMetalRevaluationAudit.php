<?php

namespace App\Filament\Resources\MetalRevaluationAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\MetalRevaluationAudits\MetalRevaluationAuditResource;
use App\Filament\Resources\MetalRevaluationAudits\Tables\MetalRevaluationAuditsTable;
use App\Filament\Support\MetalRevaluationAuditDiff;

/** One metal revaluation audit event with every changed value highlighted. */
class ViewMetalRevaluationAudit extends ViewInvoiceAudit
{
    protected static string $resource = MetalRevaluationAuditResource::class;

    public const TABLE = MetalRevaluationAuditsTable::class;

    public const DIFF = MetalRevaluationAuditDiff::class;
}
