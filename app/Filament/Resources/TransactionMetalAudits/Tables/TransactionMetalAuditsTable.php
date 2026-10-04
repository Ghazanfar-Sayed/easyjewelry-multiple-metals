<?php

namespace App\Filament\Resources\TransactionMetalAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\TransactionMetalAuditService;

class TransactionMetalAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = TransactionMetalAuditService::class;

    public const DOC_URL = '/admin/print/voucher-metal/';

    public const DOC_TABLE = 'tbl_transaction_metal_main';
}
