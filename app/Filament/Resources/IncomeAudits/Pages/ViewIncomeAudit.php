<?php

namespace App\Filament\Resources\IncomeAudits\Pages;

use App\Filament\Resources\IncomeAudits\IncomeAuditResource;
use App\Filament\Resources\IncomeAudits\Tables\IncomeAuditsTable;
use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Support\IncomeAuditDiff;

/** One Income Debit / Credit audit event with every changed value highlighted. */
class ViewIncomeAudit extends ViewInvoiceAudit
{
    protected static string $resource = IncomeAuditResource::class;

    public const TABLE = IncomeAuditsTable::class;

    public const DIFF = IncomeAuditDiff::class;
}
