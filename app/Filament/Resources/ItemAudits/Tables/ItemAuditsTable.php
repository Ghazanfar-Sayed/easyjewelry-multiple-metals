<?php

namespace App\Filament\Resources\ItemAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\ItemAuditService;

class ItemAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = ItemAuditService::class;

    public const DOC_URL = null; // items have no printable document

    public const DOC_TABLE = 'tbl_item';
}
