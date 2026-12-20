<?php

namespace App\Filament\Support;

use App\Services\IncomeAuditService;

/** InvoiceAuditDiff for Income Debit / Credit: a line is an income account with memo / amount / VAT code / VAT / total. */
class IncomeAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = IncomeAuditService::class;

    public const LINE_FIELDS = IncomeAuditService::LINE_FIELDS;
}
