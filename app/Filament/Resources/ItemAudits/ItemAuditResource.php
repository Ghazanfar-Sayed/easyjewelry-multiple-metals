<?php

namespace App\Filament\Resources\ItemAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\ItemAudits\Pages\ListItemAudits;
use App\Filament\Resources\ItemAudits\Pages\ViewItemAudit;
use App\Filament\Resources\ItemAudits\Tables\ItemAuditsTable;
use App\Models\ItemAudit;
use UnitEnum;

/**
 * Metal item audit log (classic /itemaudit + /itemauditdetail).
 * Read-only; admins only. Items are shared, so every admin sees every event.
 */
class ItemAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = ItemAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Items';

    protected static ?string $navigationLabel = 'Item Audit Log';

    protected static ?string $pluralModelLabel = 'Item Audit Log';

    protected static ?string $slug = 'item-audit';

    public const TABLE = ItemAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListItemAudits::route('/'),
            'view' => ViewItemAudit::route('/{record}'),
        ];
    }
}
