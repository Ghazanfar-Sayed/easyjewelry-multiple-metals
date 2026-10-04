<?php

namespace App\Filament\Resources\TransactionMetals;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\TransactionMetals\Pages\CreateTransactionMetal;
use App\Filament\Resources\TransactionMetals\Pages\EditTransactionMetal;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Resources\TransactionMetals\Pages\ViewTransactionMetal;
use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\Tables\TransactionMetalsTable;
use App\Models\TransactionMetalMain;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewtransactionsm.php ("Metal Transactions > View Transactions"),
 * entertransactionm.php and edittransactionm.php.
 */
class TransactionMetalResource extends Resource
{
    use HasPermissions;

    /** Role permissions transaction_metal.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'transaction_metal';

    protected static ?string $model = TransactionMetalMain::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Transactions';

    protected static ?string $modelLabel = 'transaction';

    protected static ?string $pluralModelLabel = 'Metal Transactions';

    protected static ?string $navigationLabel = 'View Transactions';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewtransactionsm.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewtransactionsm');
    }

    public static function form(Schema $schema): Schema
    {
        return TransactionMetalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TransactionMetalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionMetals::route('/'),
            'create' => CreateTransactionMetal::route('/create'),
            'view' => ViewTransactionMetal::route('/{record}'),
            'edit' => EditTransactionMetal::route('/{record}/edit'),
        ];
    }
}
