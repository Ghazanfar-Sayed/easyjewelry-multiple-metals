<?php

namespace App\Http\Controllers\Pages;

/** One purchase return audit event (admin only) — the invoice audit detail page over tbl_purchase_return_audit. */
class PurchasereturnauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return PurchasereturnauditController::auditConfig();
    }
}
