<?php

namespace App\Filament\Resources\BankTransferAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\BankTransferAuditService;

class BankTransferAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = BankTransferAuditService::class;

    public const DOC_URL = null; // bank transfers have no printable document

    public const DOC_TABLE = 'tbl_bank_transfer';
}
