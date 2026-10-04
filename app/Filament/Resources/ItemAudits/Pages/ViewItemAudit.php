<?php

namespace App\Filament\Resources\ItemAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\ItemAudits\ItemAuditResource;
use App\Filament\Resources\ItemAudits\Tables\ItemAuditsTable;
use App\Filament\Support\ItemAuditDiff;

/** One metal item audit event with every changed value highlighted. */
class ViewItemAudit extends ViewInvoiceAudit
{
    protected static string $resource = ItemAuditResource::class;

    public const TABLE = ItemAuditsTable::class;

    public const DIFF = ItemAuditDiff::class;
}
