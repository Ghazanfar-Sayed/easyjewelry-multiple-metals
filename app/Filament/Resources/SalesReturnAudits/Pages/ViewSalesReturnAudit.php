<?php

namespace App\Filament\Resources\SalesReturnAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\SalesReturnAudits\SalesReturnAuditResource;
use App\Filament\Resources\SalesReturnAudits\Tables\SalesReturnAuditsTable;
use App\Filament\Support\SalesReturnAuditDiff;

/** One sales return audit event with every changed value highlighted. */
class ViewSalesReturnAudit extends ViewInvoiceAudit
{
    protected static string $resource = SalesReturnAuditResource::class;

    public const TABLE = SalesReturnAuditsTable::class;

    public const DIFF = SalesReturnAuditDiff::class;
}
