<?php

namespace App\Filament\Resources\BillAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\BillAudits\Pages\ListBillAudits;
use App\Filament\Resources\BillAudits\Pages\ViewBillAudit;
use App\Filament\Resources\BillAudits\Tables\BillAuditsTable;
use App\Models\BillAudit;
use UnitEnum;

/**
 * Metal purchase (bill) audit log (classic /billaudit + /billauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class BillAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = BillAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Purchases';

    protected static ?string $navigationLabel = 'Bill Audit Log';

    protected static ?string $pluralModelLabel = 'Bill Audit Log';

    protected static ?string $slug = 'bill-audit';

    public const TABLE = BillAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListBillAudits::route('/'),
            'view' => ViewBillAudit::route('/{record}'),
        ];
    }
}
