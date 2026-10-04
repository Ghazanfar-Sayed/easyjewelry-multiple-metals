<?php

namespace App\Http\Controllers\Pages;

/** One bank transfer audit event (admin only) — the invoice audit detail page over tbl_bank_transfer_audit. */
class BanktransferauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return BanktransferauditController::auditConfig();
    }
}
