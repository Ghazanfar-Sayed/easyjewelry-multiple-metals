<?php

namespace App\Filament\Support;

use App\Services\PartyOpeningAuditService;

class PartyOpeningAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = PartyOpeningAuditService::class;
}
