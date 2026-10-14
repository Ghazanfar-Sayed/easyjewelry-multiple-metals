<?php

namespace App\Filament\Resources\LocationChangeAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\LocationChangeAudits\Pages\ListLocationChangeAudits;
use App\Filament\Resources\LocationChangeAudits\Pages\ViewLocationChangeAudit;
use App\Filament\Resources\LocationChangeAudits\Tables\LocationChangeAuditsTable;
use App\Models\LocationChangeAudit;
use UnitEnum;

/**
 * Location change audit log (classic /locationchangeaudit + /locationchangeauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class LocationChangeAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = LocationChangeAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory Locations';

    protected static ?string $navigationLabel = 'Location Change Audit Log';

    protected static ?string $pluralModelLabel = 'Location Change Audit Log';

    protected static ?string $slug = 'location-change-audit';

    public const TABLE = LocationChangeAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListLocationChangeAudits::route('/'),
            'view' => ViewLocationChangeAudit::route('/{record}'),
        ];
    }
}
