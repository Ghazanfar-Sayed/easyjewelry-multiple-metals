<?php

namespace App\Filament\Support;

use App\Services\LocationChangeAuditService;

/** InvoiceAuditDiff for location change batches (lines are moved barcodes: from / to location, no money). */
class LocationChangeAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = LocationChangeAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'From', 'key' => 'from_location', 'type' => 'text'],
        ['label' => 'To', 'key' => 'to_location', 'type' => 'text'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'G.Weight', 'key' => 'gweight', 'type' => 'weight'],
        ['label' => 'P.Weight', 'key' => 'pweight', 'type' => 'weight'],
    ];
}
