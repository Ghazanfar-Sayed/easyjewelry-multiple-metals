<?php

namespace App\Filament\Resources\PurchaseReturnAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\PurchaseReturnAuditService;

class PurchaseReturnAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = PurchaseReturnAuditService::class;

    /** The return's Debit Note. */
    public const DOC_URL = '/admin/print/debit-note/';

    public const DOC_TABLE = 'tbl_purchase_return';
}
