<?php

namespace App\Filament\Support;

use App\Services\TransactionCurrencyAuditService;

class TransactionCurrencyAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = TransactionCurrencyAuditService::class;
}
