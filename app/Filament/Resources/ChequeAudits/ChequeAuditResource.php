<?php

namespace App\Filament\Resources\ChequeAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\ChequeAudits\Pages\ListChequeAudits;
use App\Filament\Resources\ChequeAudits\Pages\ViewChequeAudit;
use App\Filament\Resources\ChequeAudits\Tables\ChequeAuditsTable;
use App\Models\ChequeAudit;
use UnitEnum;

/**
 * Cheque audit log (classic /chequeaudit + /chequeauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class ChequeAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = ChequeAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Cheques';

    protected static ?string $navigationLabel = 'Cheque Audit Log';

    protected static ?string $pluralModelLabel = 'Cheque Audit Log';

    protected static ?string $slug = 'cheque-audit';

    public const TABLE = ChequeAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListChequeAudits::route('/'),
            'view' => ViewChequeAudit::route('/{record}'),
        ];
    }
}
