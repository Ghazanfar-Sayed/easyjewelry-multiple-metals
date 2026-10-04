<?php

namespace App\Filament\Support;

use App\Services\ExchangeMetalAuditService;

/** InvoiceAuditDiff for metal exchanges (lines have no subtotal / VAT / total). */
class ExchangeMetalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = ExchangeMetalAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'G.Weight', 'key' => 'gweight', 'type' => 'weight'],
        ['label' => 'P.Weight', 'key' => 'pweight', 'type' => 'weight'],
        ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
        ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
    ];
}
