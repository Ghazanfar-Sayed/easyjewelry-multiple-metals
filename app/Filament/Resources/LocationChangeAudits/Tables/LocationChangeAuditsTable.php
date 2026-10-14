<?php

namespace App\Filament\Resources\LocationChangeAudits\Tables;

use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Services\LocationChangeAuditService;

class LocationChangeAuditsTable extends InvoiceAuditsTable
{
    public const SERVICE = LocationChangeAuditService::class;

    public const DOC_URL = null; // location changes have no printable document

    public const DOC_TABLE = 'tbl_location_change';
}
