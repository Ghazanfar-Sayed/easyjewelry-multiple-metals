<?php

namespace App\Filament\Resources\JournalAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\JournalAudits\Pages\ListJournalAudits;
use App\Filament\Resources\JournalAudits\Pages\ViewJournalAudit;
use App\Filament\Resources\JournalAudits\Tables\JournalAuditsTable;
use App\Models\JournalAudit;
use UnitEnum;

/**
 * Journal audit log (classic /journalaudit + /journalauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class JournalAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = JournalAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Journals';

    protected static ?string $navigationLabel = 'Journal Audit Log';

    protected static ?string $pluralModelLabel = 'Journal Audit Log';

    protected static ?string $slug = 'journal-audit';

    public const TABLE = JournalAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListJournalAudits::route('/'),
            'view' => ViewJournalAudit::route('/{record}'),
        ];
    }
}
