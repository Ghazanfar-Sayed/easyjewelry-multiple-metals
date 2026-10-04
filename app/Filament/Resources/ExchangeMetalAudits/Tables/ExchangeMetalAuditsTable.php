<?php

namespace App\Filament\Resources\ExchangeMetalAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\ExchangeMetalAuditService;

class ExchangeMetalAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = ExchangeMetalAuditService::class;

    public const DOC_URL = null; // exchanges have no printable document

    public const DOC_TABLE = 'tbl_exchange_metal';
}
