<?php

namespace App\Filament\Support;

use App\Services\AccountOpeningAuditService;

class AccountOpeningAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = AccountOpeningAuditService::class;
}
