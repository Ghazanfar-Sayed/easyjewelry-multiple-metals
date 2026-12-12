<?php

namespace App\Filament\Resources\BankTransfers\Tables;

use App\Filament\Resources\BankTransferAudits\BankTransferAuditResource;
use App\Filament\Resources\BankTransfers\Actions\BankTransferActions;
use App\Filament\Resources\Support\LegacyList;
use App\Models\BankTransfer;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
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
        $rateAccuracy = (int) cfg('exchange_rate_accuracy', 4);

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
                // the rate saved with the transfer (to amount = amount × rate); none on a transfer saved before it was kept
                TextColumn::make('exchangerate')->label('Exchange Rate')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? number_format((float) $state, $rateAccuracy) : '—'),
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
                LegacyList::link('log', 'Log', fn (BankTransfer $record) => BankTransferAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                // the printable voucher (bank_transfer.print; somebody else's only with "documents of all users")
                LegacyList::printLink(fn (BankTransfer $record) => route('admin.print.bank-transfer', ['id' => $record->id]))
                    ->tooltip('Print voucher')
                    ->visible(fn (BankTransfer $record) => MoneyVoucher::canPrint('bank_transfer.print', $record->creator)),
                ViewAction::make()->color('info'),
                BankTransferActions::edit(),
                LegacyList::deleteAction(LegacyDeleter::BANK_TRANSFER, 'transfer'),
            ]);
    }
}
