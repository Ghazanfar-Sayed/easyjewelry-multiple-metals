<?php

namespace App\Filament\Resources\SalesReturnAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\SalesReturnAuditService;

class SalesReturnAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = SalesReturnAuditService::class;

    /** The return's (Tax) Credit Note. */
    public const DOC_URL = '/admin/print/credit-note/';

    public const DOC_TABLE = 'tbl_sales_return';
}
