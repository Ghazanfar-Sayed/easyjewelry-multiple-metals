<?php

namespace App\Filament\Resources\TransactionMetalAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\TransactionMetalAudits\TransactionMetalAuditResource;
use App\Filament\Resources\TransactionMetalAudits\Tables\TransactionMetalAuditsTable;
use App\Filament\Support\TransactionMetalAuditDiff;

/** One metal transaction audit event with every changed value highlighted. */
class ViewTransactionMetalAudit extends ViewInvoiceAudit
{
    protected static string $resource = TransactionMetalAuditResource::class;

    public const TABLE = TransactionMetalAuditsTable::class;

    public const DIFF = TransactionMetalAuditDiff::class;
}
