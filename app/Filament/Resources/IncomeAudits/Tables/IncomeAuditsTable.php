<?php

namespace App\Filament\Resources\IncomeAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\IncomeAuditService;

class IncomeAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = IncomeAuditService::class;

    public const DOC_URL = '/admin/print/income/';

    public const DOC_TABLE = 'tbl_income_main';
}
