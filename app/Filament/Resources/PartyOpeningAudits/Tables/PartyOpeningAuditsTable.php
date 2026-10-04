<?php

namespace App\Filament\Resources\PartyOpeningAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\PartyOpeningAuditService;

class PartyOpeningAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = PartyOpeningAuditService::class;

    public const DOC_URL = null; // no printable document

    public const DOC_TABLE = 'tbl_party';
}
