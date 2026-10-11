<?php

namespace App\Filament\Resources\PurchaseReturnAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\PurchaseReturnAudits\Pages\ListPurchaseReturnAudits;
use App\Filament\Resources\PurchaseReturnAudits\Pages\ViewPurchaseReturnAudit;
use App\Filament\Resources\PurchaseReturnAudits\Tables\PurchaseReturnAuditsTable;
use App\Models\PurchaseReturnAudit;
use UnitEnum;

/**
 * Purchase return audit log (classic /purchasereturnaudit + /purchasereturnauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class PurchaseReturnAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = PurchaseReturnAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Purchase Return Debit Notes';

    protected static ?string $navigationLabel = 'Purchase Return Debit Note Audit Log';

    protected static ?string $pluralModelLabel = 'Purchase Return Debit Note Audit Log';

    protected static ?string $slug = 'purchase-return-audit';

    public const TABLE = PurchaseReturnAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseReturnAudits::route('/'),
            'view' => ViewPurchaseReturnAudit::route('/{record}'),
        ];
    }
}
