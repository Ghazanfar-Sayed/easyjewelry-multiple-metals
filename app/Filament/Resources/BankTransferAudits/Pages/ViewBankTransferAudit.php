<?php

namespace App\Filament\Resources\BankTransferAudits\Pages;

use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\BankTransferAudits\BankTransferAuditResource;
use App\Filament\Resources\BankTransferAudits\Tables\BankTransferAuditsTable;
use App\Filament\Support\BankTransferAuditDiff;

/** One bank transfer audit event with every changed value highlighted. */
class ViewBankTransferAudit extends ViewInvoiceAudit
{
    protected static string $resource = BankTransferAuditResource::class;

    public const TABLE = BankTransferAuditsTable::class;

    public const DIFF = BankTransferAuditDiff::class;
}
