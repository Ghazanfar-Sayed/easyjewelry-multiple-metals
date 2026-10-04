<?php

namespace App\Http\Controllers\Pages;

/** One metal exchange audit event (admin only) — the invoice audit detail page over tbl_exchange_metal_audit. */
class ExchangemetalauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return ExchangemetalauditController::auditConfig();
    }
}
