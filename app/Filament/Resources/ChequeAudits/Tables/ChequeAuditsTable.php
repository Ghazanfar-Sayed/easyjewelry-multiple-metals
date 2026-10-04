<?php

namespace App\Filament\Resources\ChequeAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\ChequeAuditService;

class ChequeAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = ChequeAuditService::class;

    public const DOC_URL = null; // cheques have no printable document

    public const DOC_TABLE = 'tbl_expense_main';
}
