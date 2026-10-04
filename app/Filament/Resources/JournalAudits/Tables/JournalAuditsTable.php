<?php

namespace App\Filament\Resources\JournalAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\JournalAuditService;

class JournalAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = JournalAuditService::class;

    public const DOC_URL = null; // journals have no printable document

    public const DOC_TABLE = 'tbl_journal';
}
