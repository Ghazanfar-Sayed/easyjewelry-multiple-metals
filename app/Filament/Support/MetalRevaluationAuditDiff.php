<?php

namespace App\Filament\Support;

use App\Services\MetalRevaluationAuditService;

/**
 * InvoiceAuditDiff for metal revaluations: every figure is shown as the old value, the new value
 * and the difference, because that pair is the whole record (lines have no subtotal / VAT / total).
 */
class MetalRevaluationAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = MetalRevaluationAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Kind', 'key' => 'kind', 'type' => 'text'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty'],
        ['label' => 'Old G.Weight', 'key' => 'old_gweight', 'type' => 'weight'],
        ['label' => 'New G.Weight', 'key' => 'new_gweight', 'type' => 'weight'],
        ['label' => 'Weight difference', 'key' => 'weight_difference', 'type' => 'weight'],
        ['label' => 'Old G.Weight Tag', 'key' => 'old_gweighttag', 'type' => 'weight'],
        ['label' => 'New G.Weight Tag', 'key' => 'new_gweighttag', 'type' => 'weight'],
        ['label' => 'Old P.Weight', 'key' => 'old_pweight', 'type' => 'weight'],
        ['label' => 'New P.Weight', 'key' => 'new_pweight', 'type' => 'weight'],
        ['label' => 'Old unit making', 'key' => 'old_unitmaking', 'type' => 'amount'],
        ['label' => 'New unit making', 'key' => 'new_unitmaking', 'type' => 'amount'],
        ['label' => 'Old making', 'key' => 'old_making', 'type' => 'amount'],
        ['label' => 'New making', 'key' => 'new_making', 'type' => 'amount'],
        ['label' => 'Amount difference', 'key' => 'amount_difference', 'type' => 'amount'],
        ['label' => 'Reason', 'key' => 'reason', 'type' => 'text'],
    ];
}
