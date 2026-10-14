<?php

namespace App\Filament\Resources\TransferMetalAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\TransferMetalAudits\Pages\ListTransferMetalAudits;
use App\Filament\Resources\TransferMetalAudits\Pages\ViewTransferMetalAudit;
use App\Filament\Resources\TransferMetalAudits\Tables\TransferMetalAuditsTable;
use App\Models\TransferMetalAudit;
use UnitEnum;

/**
 * Metal transfer audit log (classic /transfermetalaudit + /transfermetalauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class TransferMetalAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = TransferMetalAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Transfers';

    protected static ?string $navigationLabel = 'Metal Transfer Audit Log';

    protected static ?string $pluralModelLabel = 'Metal Transfer Audit Log';

    protected static ?string $slug = 'transfer-metal-audit';

    public const TABLE = TransferMetalAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListTransferMetalAudits::route('/'),
            'view' => ViewTransferMetalAudit::route('/{record}'),
        ];
    }
}
