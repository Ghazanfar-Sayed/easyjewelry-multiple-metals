<?php

namespace App\Http\Controllers\Pages;

/** One location change audit event (admin only) — the invoice audit detail page over tbl_location_change_audit. */
class LocationchangeauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return LocationchangeauditController::auditConfig();
    }
}
