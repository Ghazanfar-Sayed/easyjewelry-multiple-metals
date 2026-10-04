<?php

namespace App\Filament\Resources\TransactionCurrencyAudits;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\TransactionCurrencyAudits\Pages\ListTransactionCurrencyAudits;
use App\Filament\Resources\TransactionCurrencyAudits\Pages\ViewTransactionCurrencyAudit;
use App\Filament\Resources\TransactionCurrencyAudits\Tables\TransactionCurrencyAuditsTable;
use App\Models\TransactionCurrencyAudit;
use UnitEnum;

/**
 * Currency transaction audit log (classic /transactioncurrencyaudit + /transactioncurrencyauditdetail).
 * Read-only; admins only, branch users see their branch's events.
 */
class TransactionCurrencyAuditResource extends InvoiceAuditResource
{
    protected static ?string $model = TransactionCurrencyAudit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Currency Transactions';

    protected static ?string $navigationLabel = 'Currency Transaction Audit Log';

    protected static ?string $pluralModelLabel = 'Currency Transaction Audit Log';

    protected static ?string $slug = 'transaction-currency-audit';

    public const TABLE = TransactionCurrencyAuditsTable::class;

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionCurrencyAudits::route('/'),
            'view' => ViewTransactionCurrencyAudit::route('/{record}'),
        ];
    }
}
