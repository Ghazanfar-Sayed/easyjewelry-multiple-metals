<?php

namespace App\Filament\Resources\PurchaseReturnAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\PurchaseReturnAuditService;

class PurchaseReturnAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = PurchaseReturnAuditService::class;

    public const DOC_URL = '/bill?type=2&id=';

    public const DOC_TABLE = 'tbl_purchase_return';
}
