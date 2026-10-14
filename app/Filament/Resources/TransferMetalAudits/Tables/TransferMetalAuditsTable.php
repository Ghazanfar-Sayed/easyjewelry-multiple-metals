<?php

namespace App\Filament\Resources\TransferMetalAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\TransferMetalAuditService;

class TransferMetalAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = TransferMetalAuditService::class;

    public const DOC_URL = null; // metal transfers have no printable document

    public const DOC_TABLE = 'tbl_transfer_metal';
}
