<?php

namespace App\Filament\Resources\AccountOpeningAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\AccountOpeningAudits\AccountOpeningAuditResource;
use App\Filament\Resources\AccountOpeningAudits\Tables\AccountOpeningAuditsTable;
use App\Filament\Support\AccountOpeningAuditDiff;

/** One account opening audit log event with every changed value highlighted. */
class ViewAccountOpeningAudit extends ViewInvoiceAudit
{
    protected static string $resource = AccountOpeningAuditResource::class;

    public const TABLE = AccountOpeningAuditsTable::class;

    public const DIFF = AccountOpeningAuditDiff::class;
}
