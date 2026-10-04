<?php

namespace App\Http\Controllers\Pages;

/** One bill audit event (admin only) — the invoice audit detail page over tbl_bill_audit. */
class BillauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return BillauditController::auditConfig();
    }
}
