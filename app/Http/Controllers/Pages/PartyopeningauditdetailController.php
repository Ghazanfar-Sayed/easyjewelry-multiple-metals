<?php

namespace App\Http\Controllers\Pages;

/** One event of the party opening audit log (admin only) — the invoice audit detail page. */
class PartyopeningauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return PartyopeningauditController::auditConfig();
    }
}
