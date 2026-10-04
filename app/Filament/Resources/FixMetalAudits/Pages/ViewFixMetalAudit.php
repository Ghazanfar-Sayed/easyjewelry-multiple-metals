<?php

namespace App\Filament\Resources\FixMetalAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\FixMetalAudits\FixMetalAuditResource;
use App\Filament\Resources\FixMetalAudits\Tables\FixMetalAuditsTable;
use App\Filament\Support\FixMetalAuditDiff;

/** One metal fixing audit event with every changed value highlighted. */
class ViewFixMetalAudit extends ViewInvoiceAudit
{
    protected static string $resource = FixMetalAuditResource::class;

    public const TABLE = FixMetalAuditsTable::class;

    public const DIFF = FixMetalAuditDiff::class;
}
