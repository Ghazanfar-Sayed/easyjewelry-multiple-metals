<?php

namespace App\Filament\Resources\PurchaseReturns\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Models\PurchaseReturn;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Metal Purchase Return > View Purchase Returns" (legacy viewpurchasereturns.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, oldest date first;
 *  - Print disabled for tax-free returns (purchasereturntax = 2);
 *  - Edit (the Filament edit page, legacy editpurchasereturn.php) / Delete disabled for role 2;
 *  - delete = ajaxdelete type 22.
 */
class PurchaseReturnsTable
{
    public static function configure(Table $table): Table
    {
        $roleDisabled = fn () => Legacy::role() === 2;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'asc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('purchasereturntype'),
                TextColumn::make('id')->label('Purchase Return ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('purchasereturnrefnumber')->label('Purchase Return Ref')->searchable(),
                LegacyList::partyColumn(),
                LegacyList::quantityColumn(),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight'),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight'),
                LegacyList::moneyColumn('total', 'Total Amount'),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::timestampColumn('created_at', 'Created', 'd/M/Y H:i'),
                LegacyList::timestampColumn('edited_at', 'Edited', 'd/M/Y H:i')->color('danger'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('purchasereturntype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
            ])
            ->recordActions([
                LegacyList::printLink(fn (PurchaseReturn $record) => url('/admin/print/bill/'.$record->id.'?type=2'))
                    ->disabled(fn (PurchaseReturn $record) => (int) $record->purchasereturntax === 2)
                    ->tooltip(fn (PurchaseReturn $record) => (int) $record->purchasereturntax === 2 ? 'Tax-free returns cannot be printed' : null),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->disabled($roleDisabled)
                    ->tooltip(fn () => Legacy::role() === 2 ? 'Salesmen cannot edit purchase returns' : null),
                LegacyList::deleteAction(LegacyDeleter::PURCHASE_RETURN, 'purchase return')
                    ->disabled($roleDisabled)
                    ->tooltip(fn () => Legacy::role() === 2 ? 'Salesmen cannot delete purchase returns' : null),
            ]);
    }
}
