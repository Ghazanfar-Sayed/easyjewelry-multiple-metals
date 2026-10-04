<?php

namespace App\Filament\Resources\InvoiceAudits;

use App\Filament\Resources\InvoiceAudits\Pages\ListInvoiceAudits;
use App\Filament\Resources\InvoiceAudits\Pages\ViewInvoiceAudit;
use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Models\InvoiceAudit;
use App\Support\Legacy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Invoice audit log (legacy invoiceaudit.php + invoiceauditdetail.php).
 * Read-only; admins only, branch users see their branch's events.
 */
class InvoiceAuditResource extends Resource
{
    protected static ?string $model = InvoiceAudit::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Sales';

    protected static ?string $navigationLabel = 'Invoice Audit Log';

    protected static ?string $modelLabel = 'audit event';

    protected static ?string $pluralModelLabel = 'Invoice Audit Log';

    protected static ?string $slug = 'invoice-audit';

    protected static ?int $navigationSort = 9;

    /** Table class (SERVICE / DOC_URL / DOC_TABLE); SalesReturnAuditResource swaps it. */
    public const TABLE = InvoiceAuditsTable::class;

    /** The legacy sidebar showed the log to role 1 only. */
    public static function canAccess(): bool
    {
        return Legacy::role() === 1;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        if (Legacy::branch() !== 0 && static::TABLE::SERVICE::BRANCH_SCOPED) {
            $query->where('branch', Legacy::branch());
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return static::TABLE::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoiceAudits::route('/'),
            'view' => ViewInvoiceAudit::route('/{record}'),
        ];
    }

    /** URL of the log filtered to one invoice (used by the invoice list). */
    public static function urlForInvoice(int $invoiceId): string
    {
        return static::urlForDocument($invoiceId);
    }

    /** URL of the log filtered to one document (the table's id filter is named after the id column). */
    public static function urlForDocument(int $docId): string
    {
        $column = static::TABLE::SERVICE::DOC_ID_COLUMN;

        return static::getUrl('index', ['tableFilters' => [$column => [$column => $docId]]]);
    }
}
