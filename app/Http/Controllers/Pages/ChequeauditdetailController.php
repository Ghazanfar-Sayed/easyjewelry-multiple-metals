<?php

namespace App\Http\Controllers\Pages;

/** One cheque audit event (admin only) — the invoice audit detail page over tbl_cheque_audit. */
class ChequeauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return ChequeauditController::auditConfig();
    }
}
