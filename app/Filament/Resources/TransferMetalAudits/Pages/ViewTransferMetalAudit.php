<?php

namespace App\Filament\Resources\TransferMetalAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\TransferMetalAudits\TransferMetalAuditResource;
use App\Filament\Resources\TransferMetalAudits\Tables\TransferMetalAuditsTable;
use App\Filament\Support\TransferMetalAuditDiff;

/** One metal transfer audit event with every changed value highlighted. */
class ViewTransferMetalAudit extends ViewInvoiceAudit
{
    protected static string $resource = TransferMetalAuditResource::class;

    public const TABLE = TransferMetalAuditsTable::class;

    public const DIFF = TransferMetalAuditDiff::class;
}
