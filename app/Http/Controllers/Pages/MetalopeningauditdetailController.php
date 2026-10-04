<?php

namespace App\Http\Controllers\Pages;

/** One event of the metal opening audit log (admin only) — the invoice audit detail page. */
class MetalopeningauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return MetalopeningauditController::auditConfig();
    }
}
