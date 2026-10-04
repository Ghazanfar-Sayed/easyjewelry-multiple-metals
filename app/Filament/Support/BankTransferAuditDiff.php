<?php

namespace App\Filament\Support;

use App\Services\BankTransferAuditService;

class BankTransferAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = BankTransferAuditService::class;
}
