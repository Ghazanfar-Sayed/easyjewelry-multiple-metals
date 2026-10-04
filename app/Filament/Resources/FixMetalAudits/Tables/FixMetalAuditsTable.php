<?php

namespace App\Filament\Resources\FixMetalAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\FixMetalAuditService;

class FixMetalAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = FixMetalAuditService::class;

    public const DOC_URL = null; // fixings have no printable document

    public const DOC_TABLE = 'tbl_fix_metal';
}
