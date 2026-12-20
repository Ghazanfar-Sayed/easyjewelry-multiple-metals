<?php

namespace App\Http\Controllers\Pages;

/** One Income Debit / Credit audit event (admin only) — the invoice audit detail page over tbl_income_audit. */
class IncomeauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return IncomeauditController::auditConfig();
    }
}
