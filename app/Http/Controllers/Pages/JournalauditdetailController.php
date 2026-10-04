<?php

namespace App\Http\Controllers\Pages;

/** One journal audit event (admin only) — the invoice audit detail page over tbl_journal_audit. */
class JournalauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return JournalauditController::auditConfig();
    }
}
