<?php

namespace App\Filament\Support;

use App\Services\ItemAuditService;

class ItemAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = ItemAuditService::class;
}
