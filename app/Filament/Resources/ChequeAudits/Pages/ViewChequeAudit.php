<?php

namespace App\Filament\Resources\ChequeAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\ChequeAudits\ChequeAuditResource;
use App\Filament\Resources\ChequeAudits\Tables\ChequeAuditsTable;
use App\Filament\Support\ChequeAuditDiff;

/** One cheque audit event with every changed value highlighted. */
class ViewChequeAudit extends ViewInvoiceAudit
{
    protected static string $resource = ChequeAuditResource::class;

    public const TABLE = ChequeAuditsTable::class;

    public const DIFF = ChequeAuditDiff::class;
}
