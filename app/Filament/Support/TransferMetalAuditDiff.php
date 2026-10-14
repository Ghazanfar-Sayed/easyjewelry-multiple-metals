<?php

namespace App\Filament\Support;

use App\Services\TransferMetalAuditService;

class TransferMetalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = TransferMetalAuditService::class;
}
