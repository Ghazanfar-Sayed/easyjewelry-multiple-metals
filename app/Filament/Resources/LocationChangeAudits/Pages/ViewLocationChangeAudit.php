<?php

namespace App\Filament\Resources\LocationChangeAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\LocationChangeAudits\LocationChangeAuditResource;
use App\Filament\Resources\LocationChangeAudits\Tables\LocationChangeAuditsTable;
use App\Filament\Support\LocationChangeAuditDiff;

/** One location change audit event with every changed value highlighted. */
class ViewLocationChangeAudit extends ViewInvoiceAudit
{
    protected static string $resource = LocationChangeAuditResource::class;

    public const TABLE = LocationChangeAuditsTable::class;

    public const DIFF = LocationChangeAuditDiff::class;
}
