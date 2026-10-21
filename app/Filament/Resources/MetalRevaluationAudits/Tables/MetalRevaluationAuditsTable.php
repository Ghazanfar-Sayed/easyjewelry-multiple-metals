<?php

namespace App\Filament\Resources\MetalRevaluationAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\MetalRevaluationAuditService;

class MetalRevaluationAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = MetalRevaluationAuditService::class;

    public const DOC_URL = null; // the document's own report page is reached from the view page

    public const DOC_TABLE = 'tbl_metal_revaluation';
}
