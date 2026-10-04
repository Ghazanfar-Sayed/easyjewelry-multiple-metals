<?php

namespace App\Filament\Resources\TransactionMetalAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\TransactionMetalAudits\Pages\ListTransactionMetalAudits;
use App\Filament\Resources\TransactionMetalAudits\Pages\ViewTransactionMetalAudit;
use App\Filament\Resources\TransactionMetalAudits\Tables\TransactionMetalAuditsTable;
use App\Models\TransactionMetalAudit;
use UnitEnum;

/**
 * Metal transaction audit log (classic /transactionmetalaudit + /transactionmetalauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class TransactionMetalAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = TransactionMetalAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Transactions';

    protected static ?string $navigationLabel = 'Metal Transaction Audit Log';

    protected static ?string $pluralModelLabel = 'Metal Transaction Audit Log';

    protected static ?string $slug = 'transaction-metal-audit';

    public const TABLE = TransactionMetalAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionMetalAudits::route('/'),
            'view' => ViewTransactionMetalAudit::route('/{record}'),
        ];
    }
}
