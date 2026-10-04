<?php

namespace App\Filament\Resources\AccountOpeningAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\AccountOpeningAuditService;

class AccountOpeningAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = AccountOpeningAuditService::class;

    public const DOC_URL = null; // no printable document

    public const DOC_TABLE = 'tbl_account';
}
