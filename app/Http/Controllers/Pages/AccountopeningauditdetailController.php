<?php

namespace App\Http\Controllers\Pages;

/** One event of the account opening audit log (admin only) — the invoice audit detail page. */
class AccountopeningauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return AccountopeningauditController::auditConfig();
    }
}
