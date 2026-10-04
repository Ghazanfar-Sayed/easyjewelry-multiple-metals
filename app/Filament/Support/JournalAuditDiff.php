<?php

namespace App\Filament\Support;

use App\Services\JournalAuditService;

class JournalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = JournalAuditService::class;
}
