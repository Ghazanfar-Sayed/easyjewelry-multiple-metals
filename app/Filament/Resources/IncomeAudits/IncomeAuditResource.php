<?php

namespace App\Filament\Resources\IncomeAudits;

use App\Filament\Resources\IncomeAudits\Pages\ListIncomeAudits;
use App\Filament\Resources\IncomeAudits\Pages\ViewIncomeAudit;
use App\Filament\Resources\IncomeAudits\Tables\IncomeAuditsTable;
use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Models\IncomeAudit;
use UnitEnum;

/**
 * Income Debit / Credit audit log (classic /incomeaudit + /incomeauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class IncomeAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = IncomeAudit::class;

    /** Next to the Income Debit / Credit list and the Cheque Audit Log. */
    protected static string|UnitEnum|null $navigationGroup = 'Cheques';

    protected static ?string $navigationLabel = 'Income Audit Log';

    protected static ?string $pluralModelLabel = 'Income Audit Log';

    protected static ?string $slug = 'income-audit';

    public const TABLE = IncomeAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListIncomeAudits::route('/'),
            'view' => ViewIncomeAudit::route('/{record}'),
        ];
    }
}
