<?php

namespace App\Filament\Resources\TransactionCurrencyAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\TransactionCurrencyAudits\TransactionCurrencyAuditResource;
use App\Filament\Resources\TransactionCurrencyAudits\Tables\TransactionCurrencyAuditsTable;
use App\Filament\Support\TransactionCurrencyAuditDiff;

/** One currency transaction audit event with every changed value highlighted. */
class ViewTransactionCurrencyAudit extends ViewInvoiceAudit
{
    protected static string $resource = TransactionCurrencyAuditResource::class;

    public const TABLE = TransactionCurrencyAuditsTable::class;

    public const DIFF = TransactionCurrencyAuditDiff::class;
}
