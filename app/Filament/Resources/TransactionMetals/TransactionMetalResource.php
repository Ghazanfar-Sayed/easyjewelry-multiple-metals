<?php

namespace App\Filament\Resources\TransactionMetals;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Resources\TransactionMetals\Pages\ViewTransactionMetal;
use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\Tables\TransactionMetalsTable;
use App\Models\TransactionMetalMain;
use App\Support\LegacyAccess;
use App\Support\MetalTransactionKind;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewtransactionsm.php ("Metal Transactions > View Transactions"),
 * entertransactionm.php and edittransactionm.php. Enter and Edit are modals of the list / view pages
 * (Actions\TransactionMetalActions), like "Open Position"; there is no create or edit page.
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

    protected static ?int $navigationSort = 3;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewtransactionsm.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewtransactionsm');
    }

    /** Legacy sidebar "Enter Transaction" before "View Transactions", plus the P2P preset of the same form. */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        foreach ([MetalTransactionKind::NORMAL => 'Enter Transaction', MetalTransactionKind::P2P => 'Enter P2P Transaction'] as $kind => $label) {
            $items[] = NavigationItem::make($label)
                ->group(static::getNavigationGroup())
                ->sort($kind === MetalTransactionKind::P2P ? 2 : 1)
                ->url(fn () => static::createUrl($kind))
                ->visible(fn () => LegacyAccess::allows('entertransactionm'));
        }

        return $items;
    }

    /** The list with the Enter Transaction modal open (?action=create, ?action=createP2p for a party-to-party transaction). */
    public static function createUrl(string $kind = MetalTransactionKind::NORMAL): string
    {
        return static::getUrl('index', ['action' => $kind === MetalTransactionKind::P2P ? 'createP2p' : 'create']);
    }

    /** The view page with the Edit modal open (the legacy edittransactionm.php?id= links). */
    public static function editUrl(int|string $id): string
    {
        return static::getUrl('view', ['record' => $id, 'action' => 'edit']);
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
            'view' => ViewTransactionMetal::route('/{record}'),
        ];
    }
}
