<?php

namespace App\Filament\Resources\SalesReturnAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\SalesReturnAudits\Pages\ListSalesReturnAudits;
use App\Filament\Resources\SalesReturnAudits\Pages\ViewSalesReturnAudit;
use App\Filament\Resources\SalesReturnAudits\Tables\SalesReturnAuditsTable;
use App\Models\SalesReturnAudit;
use UnitEnum;

/**
 * Sales return audit log (classic /salesreturnaudit + /salesreturnauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class SalesReturnAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = SalesReturnAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Sales Return Credit Notes';

    protected static ?string $navigationLabel = 'Sales Return Credit Note Audit Log';

    protected static ?string $pluralModelLabel = 'Sales Return Credit Note Audit Log';

    protected static ?string $slug = 'sales-return-audit';

    public const TABLE = SalesReturnAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListSalesReturnAudits::route('/'),
            'view' => ViewSalesReturnAudit::route('/{record}'),
        ];
    }
}
