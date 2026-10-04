<?php

namespace App\Filament\Support;

use App\Services\TransactionMetalAuditService;

/** InvoiceAuditDiff for metal transactions (lines carry no making / money). */
class TransactionMetalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = TransactionMetalAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'G.Weight', 'key' => 'gweight', 'type' => 'weight'],
        ['label' => 'P.Weight', 'key' => 'pweight', 'type' => 'weight'],
    ];
}
