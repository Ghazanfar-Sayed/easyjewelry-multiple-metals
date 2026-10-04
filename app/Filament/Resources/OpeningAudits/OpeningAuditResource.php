<?php

namespace App\Filament\Resources\OpeningAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\OpeningAudits\Pages\ListOpeningAudits;
use App\Filament\Resources\OpeningAudits\Pages\ViewOpeningAudit;
use App\Filament\Resources\OpeningAudits\Tables\OpeningAuditsTable;
use App\Models\OpeningAudit;
use UnitEnum;

/**
 * Metal Opening Audit Log (classic /metalopeningaudit + /metalopeningauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class OpeningAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = OpeningAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Metal Opening Audit Log';

    protected static ?string $pluralModelLabel = 'Metal Opening Audit Log';

    protected static ?string $slug = 'metal-opening-audit';

    public const TABLE = OpeningAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningAudits::route('/'),
            'view' => ViewOpeningAudit::route('/{record}'),
        ];
    }
}
