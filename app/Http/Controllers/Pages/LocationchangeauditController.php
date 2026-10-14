<?php

namespace App\Http\Controllers\Pages;

use App\Services\LocationChangeAuditService;

/** Location change audit log (admin only) — the invoice audit list over tbl_location_change_audit. */
class LocationchangeauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => LocationChangeAuditService::class,
            'diff' => \App\Filament\Support\LocationChangeAuditDiff::class,
            'noun' => 'Location change',
            'plural' => 'location changes',
            'title' => 'Location Change Audit Log',
            'subtitle' => 'Who moved which barcodes between inventory locations',
            'param' => 'batch',
            'listUrl' => '/locationchangeaudit',
            'detailUrl' => '/locationchangeauditdetail',
            'printUrl' => null, // location changes have no printable document
            'docTable' => 'tbl_location_change',
        ];
    }
}
