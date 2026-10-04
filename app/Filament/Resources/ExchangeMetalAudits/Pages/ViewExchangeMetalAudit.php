<?php

namespace App\Filament\Resources\ExchangeMetalAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\ExchangeMetalAudits\ExchangeMetalAuditResource;
use App\Filament\Resources\ExchangeMetalAudits\Tables\ExchangeMetalAuditsTable;
use App\Filament\Support\ExchangeMetalAuditDiff;

/** One metal exchange audit event with every changed value highlighted. */
class ViewExchangeMetalAudit extends ViewInvoiceAudit
{
    protected static string $resource = ExchangeMetalAuditResource::class;

    public const TABLE = ExchangeMetalAuditsTable::class;

    public const DIFF = ExchangeMetalAuditDiff::class;
}
