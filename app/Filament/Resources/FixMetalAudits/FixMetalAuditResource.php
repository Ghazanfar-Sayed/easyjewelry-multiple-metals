<?php

namespace App\Filament\Resources\FixMetalAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\FixMetalAudits\Pages\ListFixMetalAudits;
use App\Filament\Resources\FixMetalAudits\Pages\ViewFixMetalAudit;
use App\Filament\Resources\FixMetalAudits\Tables\FixMetalAuditsTable;
use App\Models\FixMetalAudit;
use UnitEnum;

/**
 * Metal fixing audit log (classic /fixmetalaudit + /fixmetalauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class FixMetalAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = FixMetalAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Fixings';

    protected static ?string $navigationLabel = 'Fixing Audit Log';

    protected static ?string $pluralModelLabel = 'Fixing Audit Log';

    protected static ?string $slug = 'fixing-audit';

    public const TABLE = FixMetalAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListFixMetalAudits::route('/'),
            'view' => ViewFixMetalAudit::route('/{record}'),
        ];
    }
}
