<?php

namespace App\Filament\Resources\AccountOpeningAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\AccountOpeningAudits\Pages\ListAccountOpeningAudits;
use App\Filament\Resources\AccountOpeningAudits\Pages\ViewAccountOpeningAudit;
use App\Filament\Resources\AccountOpeningAudits\Tables\AccountOpeningAuditsTable;
use App\Models\AccountOpeningAudit;
use UnitEnum;

/**
 * Account Opening Audit Log (classic /accountopeningaudit + /accountopeningauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class AccountOpeningAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = AccountOpeningAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Account Opening Audit Log';

    protected static ?string $pluralModelLabel = 'Account Opening Audit Log';

    protected static ?string $slug = 'account-opening-audit';

    public const TABLE = AccountOpeningAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListAccountOpeningAudits::route('/'),
            'view' => ViewAccountOpeningAudit::route('/{record}'),
        ];
    }
}
