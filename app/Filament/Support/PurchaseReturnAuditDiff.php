<?php

namespace App\Filament\Support;

use App\Services\PurchaseReturnAuditService;

/** InvoiceAuditDiff for purchase return audit events (tbl_purchase_return_audit). */
class PurchaseReturnAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = PurchaseReturnAuditService::class;
}
