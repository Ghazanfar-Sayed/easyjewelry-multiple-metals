<?php

namespace App\Filament\Resources\BillAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\BillAudits\BillAuditResource;
use App\Filament\Resources\BillAudits\Tables\BillAuditsTable;
use App\Filament\Support\BillAuditDiff;

/** One bill audit event with every changed value highlighted. */
class ViewBillAudit extends ViewInvoiceAudit
{
    protected static string $resource = BillAuditResource::class;

    public const TABLE = BillAuditsTable::class;

    public const DIFF = BillAuditDiff::class;
}
