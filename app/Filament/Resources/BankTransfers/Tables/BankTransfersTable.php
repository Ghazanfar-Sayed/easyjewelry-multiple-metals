<?php

namespace App\Filament\Resources\BankTransfers\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Models\BankTransfer;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Bank Transfers > View Transfers" (legacy viewtransfersbt.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest date first;
 *  - from / to bank shown as "Type > [Sub-account > ] Account" with each account's own currency;
 *  - no disabled rules on the legacy page;
 *  - delete = ajaxdelete type 18.
 */
class BankTransfersTable
{
    public static function accountCurrency(int|string|null $accountId): ?string
    {
        return fetchcurrencyabb(DB::table('tbl_account')->where('id', (int) $accountId)->value('currency') ?? 0);
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Transfer ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                TextColumn::make('from_bank_account')->label('From Bank')->html()
                    ->state(fn (BankTransfer $record) => new HtmlString(LegacyList::accountPath($record->from_bank_account))),
                TextColumn::make('amount')->label('Amount')->sortable()->html()
                    ->formatStateUsing(fn ($state, BankTransfer $record) => LegacyList::amount($state, $amountAccuracy, self::accountCurrency($record->from_bank_account))),
                TextColumn::make('to_bank_account')->label('To Bank')->html()
                    ->state(fn (BankTransfer $record) => new HtmlString(LegacyList::accountPath($record->to_bank_account))),
                TextColumn::make('to_amount')->label('Amount')->sortable()->html()
                    ->formatStateUsing(fn ($state, BankTransfer $record) => LegacyList::amount($state, $amountAccuracy, self::accountCurrency($record->to_bank_account))),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::timestampColumn('created_at', 'Created At'),
                LegacyList::timestampColumn('edited_at', 'Edited At'),
                LegacyList::branchColumn()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (BankTransfer $record) => \App\Filament\Resources\BankTransferAudits\BankTransferAuditResource::urlForDocument((int) $record->id), 'info', \Filament\Support\Icons\Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                LegacyList::deleteAction(LegacyDeleter::BANK_TRANSFER, 'transfer'),
            ]);
    }
}
