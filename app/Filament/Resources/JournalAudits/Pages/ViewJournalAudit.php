<?php

namespace App\Filament\Resources\JournalAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\JournalAudits\JournalAuditResource;
use App\Filament\Resources\JournalAudits\Tables\JournalAuditsTable;
use App\Filament\Support\JournalAuditDiff;

/** One journal audit event with every changed value highlighted. */
class ViewJournalAudit extends ViewInvoiceAudit
{
    protected static string $resource = JournalAuditResource::class;

    public const TABLE = JournalAuditsTable::class;

    public const DIFF = JournalAuditDiff::class;
}
