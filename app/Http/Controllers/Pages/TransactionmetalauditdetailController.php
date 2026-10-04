<?php

namespace App\Http\Controllers\Pages;

/** One metal transaction audit event (admin only) — the invoice audit detail page over tbl_transaction_metal_audit. */
class TransactionmetalauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return TransactionmetalauditController::auditConfig();
    }
}
