<?php

namespace App\Filament\Support;

use App\Services\SalesReturnAuditService;

/** InvoiceAuditDiff for sales return audit events (tbl_sales_return_audit). */
class SalesReturnAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = SalesReturnAuditService::class;
}
