<?php

namespace App\Http\Controllers\Pages;

/** One currency transaction audit event (admin only) — the invoice audit detail page over tbl_transaction_currency_audit. */
class TransactioncurrencyauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return TransactioncurrencyauditController::auditConfig();
    }
}
