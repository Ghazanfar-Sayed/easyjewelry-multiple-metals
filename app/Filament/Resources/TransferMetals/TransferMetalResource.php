<?php

namespace App\Filament\Resources\TransferMetals;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\TransferMetals\Pages\ListTransferMetals;
use App\Filament\Resources\TransferMetals\Tables\TransferMetalsTable;
use App\Models\TransferMetal;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

/**
 * List-only Filament replacement for viewtransfersmt.php ("Metal Transfers > View Transfers").
 * The transfer forms live on the App\Filament\Pages\TransferMetal page.
 */
class TransferMetalResource extends Resource
{
    use HasPermissions;

    /** Role permissions transfer_metal.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'transfer_metal';

    protected static ?string $model = TransferMetal::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Transfers';

    protected static ?string $modelLabel = 'transfer';

    protected static ?string $pluralModelLabel = 'Metal Transfers';

    protected static ?string $navigationLabel = 'View Transfers';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewtransfersmt');
    }

    public static function table(Table $table): Table
    {
        return TransferMetalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransferMetals::route('/'),
        ];
    }
}
