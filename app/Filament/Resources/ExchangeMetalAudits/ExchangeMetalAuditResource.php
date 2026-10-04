<?php

namespace App\Filament\Resources\ExchangeMetalAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\ExchangeMetalAudits\Pages\ListExchangeMetalAudits;
use App\Filament\Resources\ExchangeMetalAudits\Pages\ViewExchangeMetalAudit;
use App\Filament\Resources\ExchangeMetalAudits\Tables\ExchangeMetalAuditsTable;
use App\Models\ExchangeMetalAudit;
use UnitEnum;

/**
 * Metal exchange audit log (classic /exchangemetalaudit + /exchangemetalauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class ExchangeMetalAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = ExchangeMetalAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Exchanges';

    protected static ?string $navigationLabel = 'Exchange Audit Log';

    protected static ?string $pluralModelLabel = 'Exchange Audit Log';

    protected static ?string $slug = 'exchange-audit';

    public const TABLE = ExchangeMetalAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListExchangeMetalAudits::route('/'),
            'view' => ViewExchangeMetalAudit::route('/{record}'),
        ];
    }
}
