<?php

namespace App\Filament\Resources\BankTransfers;

use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Filament\Resources\BankTransfers\Pages\ViewBankTransfer;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Filament\Resources\BankTransfers\Tables\BankTransfersTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\BankTransfer;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewtransfersbt.php ("Bank Transfers > View Transfers"),
 * entertransferbt.php and edittransferbt.php.
 */
class BankTransferResource extends Resource
{
    use HasPermissions;

    /** Role permissions bank_transfer.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'bank_transfer';

    protected static ?string $model = BankTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Bank Transfers';

    protected static ?string $modelLabel = 'transfer';

    protected static ?string $pluralModelLabel = 'Bank Transfers';

    protected static ?string $navigationLabel = 'View Transfers';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewtransfersbt.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewtransfersbt');
    }

    public static function form(Schema $schema): Schema
    {
        return BankTransferForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BankTransfersTable::configure($table);
    }

    /** The list with the Enter Transfer modal open (?action=create; the legacy entertransferbt.php links). */
    public static function createUrl(): string
    {
        return static::getUrl('index', ['action' => 'create']);
    }

    /** The view page with the Edit modal open (the legacy edittransferbt.php?id= links). */
    public static function editUrl(int|string $id): string
    {
        return static::getUrl('view', ['record' => $id, 'action' => 'edit']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankTransfers::route('/'),
            'view' => ViewBankTransfer::route('/{record}'),
        ];
    }
}
