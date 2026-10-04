<?php

namespace App\Filament\Resources\PurchaseReturnAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\PurchaseReturnAudits\PurchaseReturnAuditResource;
use App\Filament\Resources\PurchaseReturnAudits\Tables\PurchaseReturnAuditsTable;
use App\Filament\Support\PurchaseReturnAuditDiff;

/** One purchase return audit event with every changed value highlighted. */
class ViewPurchaseReturnAudit extends ViewInvoiceAudit
{
    protected static string $resource = PurchaseReturnAuditResource::class;

    public const TABLE = PurchaseReturnAuditsTable::class;

    public const DIFF = PurchaseReturnAuditDiff::class;
}
