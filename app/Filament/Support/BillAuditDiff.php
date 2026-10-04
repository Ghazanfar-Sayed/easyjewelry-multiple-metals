<?php

namespace App\Filament\Support;

use App\Services\BillAuditService;

/** InvoiceAuditDiff for bill (metal purchase) audit events (tbl_bill_audit). */
class BillAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = BillAuditService::class;
}
