<?php

namespace App\Filament\Support;

use App\Services\OpeningAuditService;

/** InvoiceAuditDiff for metal openings (lines carry no subtotal / VAT / total). */
class OpeningAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = OpeningAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'G.Weight', 'key' => 'gweight', 'type' => 'weight'],
        ['label' => 'P.Weight', 'key' => 'pweight', 'type' => 'weight'],
        ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
        ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
    ];
}
