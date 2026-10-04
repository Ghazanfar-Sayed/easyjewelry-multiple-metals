<?php

namespace App\Http\Controllers\Pages;

/** One metal fixing audit event (admin only) — the invoice audit detail page over tbl_fix_metal_audit. */
class FixmetalauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return FixmetalauditController::auditConfig();
    }
}
