<?php

namespace App\Filament\Resources\OpeningAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\OpeningAuditService;

class OpeningAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = OpeningAuditService::class;

    public const DOC_URL = null; // no printable document

    public const DOC_TABLE = 'tbl_opening';
}
