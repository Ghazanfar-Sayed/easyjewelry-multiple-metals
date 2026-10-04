<?php

namespace App\Filament\Resources\BankTransferAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\BankTransferAudits\Pages\ListBankTransferAudits;
use App\Filament\Resources\BankTransferAudits\Pages\ViewBankTransferAudit;
use App\Filament\Resources\BankTransferAudits\Tables\BankTransferAuditsTable;
use App\Models\BankTransferAudit;
use UnitEnum;

/**
 * Bank transfer audit log (classic /banktransferaudit + /banktransferauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class BankTransferAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = BankTransferAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Bank Transfers';

    protected static ?string $navigationLabel = 'Bank Transfer Audit Log';

    protected static ?string $pluralModelLabel = 'Bank Transfer Audit Log';

    protected static ?string $slug = 'bank-transfer-audit';

    public const TABLE = BankTransferAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListBankTransferAudits::route('/'),
            'view' => ViewBankTransferAudit::route('/{record}'),
        ];
    }
}
