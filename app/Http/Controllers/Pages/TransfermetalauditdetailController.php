<?php

namespace App\Http\Controllers\Pages;

/** One metal transfer audit event (admin only) — the invoice audit detail page over tbl_transfer_metal_audit. */
class TransfermetalauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return TransfermetalauditController::auditConfig();
    }
}
