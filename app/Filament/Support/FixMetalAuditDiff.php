<?php

namespace App\Filament\Support;

use App\Services\FixMetalAuditService;

class FixMetalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = FixMetalAuditService::class;
}
