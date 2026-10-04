<?php

namespace App\Http\Controllers\Pages;

/** One sales return audit event (admin only) — the invoice audit detail page over tbl_sales_return_audit. */
class SalesreturnauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return SalesreturnauditController::auditConfig();
    }
}
