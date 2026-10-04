<?php

namespace App\Filament\Resources\OpeningAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\OpeningAudits\OpeningAuditResource;
use App\Filament\Resources\OpeningAudits\Tables\OpeningAuditsTable;
use App\Filament\Support\OpeningAuditDiff;

/** One metal opening audit log event with every changed value highlighted. */
class ViewOpeningAudit extends ViewInvoiceAudit
{
    protected static string $resource = OpeningAuditResource::class;

    public const TABLE = OpeningAuditsTable::class;

    public const DIFF = OpeningAuditDiff::class;
}
