<?php

namespace App\Filament\Resources\SalesReturnAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\SalesReturnAuditService;

class SalesReturnAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = SalesReturnAuditService::class;

    public const DOC_URL = '/invoice?type=2&id=';

    public const DOC_TABLE = 'tbl_sales_return';
}
