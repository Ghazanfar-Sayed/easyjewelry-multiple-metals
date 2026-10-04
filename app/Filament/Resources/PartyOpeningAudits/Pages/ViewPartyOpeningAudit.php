<?php

namespace App\Filament\Resources\PartyOpeningAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\PartyOpeningAudits\PartyOpeningAuditResource;
use App\Filament\Resources\PartyOpeningAudits\Tables\PartyOpeningAuditsTable;
use App\Filament\Support\PartyOpeningAuditDiff;

/** One party opening audit log event with every changed value highlighted. */
class ViewPartyOpeningAudit extends ViewInvoiceAudit
{
    protected static string $resource = PartyOpeningAuditResource::class;

    public const TABLE = PartyOpeningAuditsTable::class;

    public const DIFF = PartyOpeningAuditDiff::class;
}
