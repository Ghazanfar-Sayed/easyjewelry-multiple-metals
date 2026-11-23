<?php

namespace App\Filament\Resources\PurchaseReturns\Tables;

use App\Filament\Resources\PurchaseReturnAudits\PurchaseReturnAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\PurchaseReturn;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\PostedDocument;
use App\Support\VoidedDocument;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Metal Purchase Return > View Purchase Returns" (legacy viewpurchasereturns.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, oldest date first;
 *  - Print = the Debit Note (/admin/print/debit-note/{id}); unlike the legacy list, tax-free
 *    returns print too (without the VAT columns);
 *  - Edit (the Filament edit page, legacy editpurchasereturn.php) / Delete disabled for role 2;
 *  - delete = ajaxdelete type 22.
 */
class PurchaseReturnsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'asc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('purchasereturntype'),
                TextColumn::make('id')->label('Purchase Return ID')->sortable()->searchable()->weight('bold'),
                VoidActions::statusColumn(),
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
                EInvoiceActions::statusColumn('purchasereturn'), // e-invoicing register (B2): Draft / Due soon / OVERDUE / Posted
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('purchasereturntype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (PurchaseReturn $record) => PurchaseReturnAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (PurchaseReturn $record) => url('/admin/print/debit-note/'.$record->id)),
                LegacyList::ftaPrintLink(fn (PurchaseReturn $record) => url('/admin/print/debit-note/'.$record->id), 'purchasereturn'),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')->hidden(fn ($record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record)),
                VoidActions::void(LegacyDeleter::PURCHASE_RETURN, 'purchase return'),
                LegacyList::deleteAction(LegacyDeleter::PURCHASE_RETURN, 'purchase return'),
            ]);
    }
}
