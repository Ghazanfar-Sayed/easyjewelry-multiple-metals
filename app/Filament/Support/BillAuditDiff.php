<?php

namespace App\Filament\Support;

use App\Services\BillAuditService;

/** InvoiceAuditDiff for bill (metal purchase) audit events (tbl_bill_audit). */
class BillAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = BillAuditService::class;

    public const LINE_FIELDS = [
        ...parent::LINE_FIELDS,
        // grams between the pure weight at the actual and at the standard purity (App\Support\PurityDifference)
        ['label' => 'Purity diff.', 'key' => 'purity_diff', 'type' => 'weight'],
    ];
}
