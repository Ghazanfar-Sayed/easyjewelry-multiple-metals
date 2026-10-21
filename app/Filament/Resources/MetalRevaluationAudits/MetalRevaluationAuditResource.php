<?php

namespace App\Filament\Resources\MetalRevaluationAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\MetalRevaluationAudits\Pages\ListMetalRevaluationAudits;
use App\Filament\Resources\MetalRevaluationAudits\Pages\ViewMetalRevaluationAudit;
use App\Filament\Resources\MetalRevaluationAudits\Tables\MetalRevaluationAuditsTable;
use App\Models\MetalRevaluationAudit;
use UnitEnum;

/**
 * Metal revaluation audit log (classic /metalrevaluationaudit + /metalrevaluationauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class MetalRevaluationAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = MetalRevaluationAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Revaluations';

    protected static ?string $navigationLabel = 'Revaluation Audit Log';

    protected static ?string $pluralModelLabel = 'Revaluation Audit Log';

    protected static ?string $slug = 'metal-revaluation-audit';

    public const TABLE = MetalRevaluationAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListMetalRevaluationAudits::route('/'),
            'view' => ViewMetalRevaluationAudit::route('/{record}'),
        ];
    }
}
