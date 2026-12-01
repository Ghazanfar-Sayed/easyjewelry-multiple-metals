<?php

namespace App\Filament\Resources\BillAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\BillAuditService;

class BillAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = BillAuditService::class;

    public const DOC_URL = '/admin/print/bill/';

    public const DOC_TABLE = 'tbl_bill';
}
