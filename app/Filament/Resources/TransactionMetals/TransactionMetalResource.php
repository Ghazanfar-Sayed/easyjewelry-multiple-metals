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
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTransactionKind;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

use function Filament\Support\original_request;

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
                ->isActiveWhen(fn (): bool => original_request()->routeIs(CreateTransactionMetal::getRouteName())
                    && MetalTransactionKind::requested(original_request()->query('kind')) === $kind)
                ->visible(fn () => LegacyAccess::allows('entertransactionm'));
        }

        return $items;
    }

    /** entertransactionm.php?branch= (the user's branch), with ?kind=p2p for a party-to-party transaction. */
    public static function createUrl(string $kind = MetalTransactionKind::NORMAL): string
    {
        $query = ['branch' => Legacy::branch()];
        if ($kind === MetalTransactionKind::P2P) {
            $query['kind'] = MetalTransactionKind::P2P;
        }

        return static::getUrl('create', $query);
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
