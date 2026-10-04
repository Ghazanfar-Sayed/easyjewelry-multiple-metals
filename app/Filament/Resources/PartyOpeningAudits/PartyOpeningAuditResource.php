<?php

namespace App\Filament\Resources\PartyOpeningAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\PartyOpeningAudits\Pages\ListPartyOpeningAudits;
use App\Filament\Resources\PartyOpeningAudits\Pages\ViewPartyOpeningAudit;
use App\Filament\Resources\PartyOpeningAudits\Tables\PartyOpeningAuditsTable;
use App\Models\PartyOpeningAudit;
use UnitEnum;

/**
 * Party Opening Audit Log (classic /partyopeningaudit + /partyopeningauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class PartyOpeningAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = PartyOpeningAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Party Opening Audit Log';

    protected static ?string $pluralModelLabel = 'Party Opening Audit Log';

    protected static ?string $slug = 'party-opening-audit';

    public const TABLE = PartyOpeningAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListPartyOpeningAudits::route('/'),
            'view' => ViewPartyOpeningAudit::route('/{record}'),
        ];
    }
}
