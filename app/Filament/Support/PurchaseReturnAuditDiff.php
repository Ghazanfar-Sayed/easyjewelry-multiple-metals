<?php

namespace App\Filament\Support;

use App\Services\PurchaseReturnAuditService;

/** InvoiceAuditDiff for purchase return audit events (tbl_purchase_return_audit). */
class PurchaseReturnAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = PurchaseReturnAuditService::class;

    public const LINE_FIELDS = [
        ...parent::LINE_FIELDS,
        // grams between the pure weight at the actual and at the standard purity (App\Support\PurityDifference)
        ['label' => 'Purity diff.', 'key' => 'purity_diff', 'type' => 'weight'],
    ];
}
