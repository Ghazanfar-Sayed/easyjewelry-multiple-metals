<?php

namespace App\Filament\Resources\TransactionCurrencyAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\TransactionCurrencyAuditService;

class TransactionCurrencyAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = TransactionCurrencyAuditService::class;

    public const DOC_URL = '/admin/print/voucher-currency/';

    public const DOC_TABLE = 'tbl_transaction_currency';
}
