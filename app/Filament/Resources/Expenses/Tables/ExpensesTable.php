<?php

namespace App\Filament\Resources\Expenses\Tables;

use App\Filament\Resources\ChequeAudits\ChequeAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Models\ExpenseMain;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use App\Support\PostDatedCheque;
use App\Support\PostedDocument;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "Cheques > View Cheques" (legacy viewexpenses.php, tbl_expense_main).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest date first;
 *  - Edit opens the Filament EditExpense page (replaces editexpense.php);
 *  - View / Edit / Delete disabled when the cheque closed a scheme (closeschemedetailsidpaid != 0);
 *  - bank shown as "Type > [Sub-account > ] Account (CUR) (Branch)";
 *  - creator + created timestamp, editor + edited timestamp ("-" when never edited);
 *  - delete = ajaxdelete type 15 (tbl_expense_main + tbl_expense lines).
 */
class ExpensesTable
{
    public static function locked(ExpenseMain $record): bool
    {
        return (int) ($record->closeschemedetailsidpaid ?? 0) !== 0;
    }

    public static function lockedTooltip(ExpenseMain $record): ?string
    {
        return self::locked($record) ? 'This cheque closed a scheme and is managed from there' : null;
    }

    public static function configure(Table $table): Table
    {
        $rateAccuracy = (int) cfg('exchange_rate_accuracy', 4);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Cheque ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('payment_mode')->label('Payment terms')->badge()
                    ->formatStateUsing(fn ($state) => ChequePayment::label($state))
                    ->color(fn ($state) => ChequePayment::isCredit($state) ? 'info' : 'success'),
                TextColumn::make('chequenumber')->label('Cheque number')->searchable()->placeholder('-'),
                TextColumn::make('chequedate')->label('Cheque date')->date('d/m/Y')->sortable()->placeholder('-')
                    ->description(fn (ExpenseMain $record) => PostDatedCheque::is($record->chequedate, date('Y-m-d')) ? 'Post dated' : null),
                TextColumn::make('expense_account')->label('Bank')->html()
                    // a Credit Party cheque was not paid from a bank: it is owed to the party in the Party column
                    ->state(fn (ExpenseMain $record) => ChequePayment::isCredit($record->payment_mode)
                        ? '-'
                        : new HtmlString(LegacyList::accountPath($record->expense_account, withCurrency: true, withBranch: true))),
                LegacyList::partyColumn('party', 'Party'),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                LegacyList::moneyColumn('total', 'Amount'),
                // the rate saved with the cheque (its currency -> AED); none on a cheque saved without one
                TextColumn::make('exchangerate')->label('Exchange Rate')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? number_format((float) $state, $rateAccuracy) : '—'),
                TextColumn::make('creator')->label('Creator')->html()
                    ->state(fn (ExpenseMain $record) => new HtmlString(
                        '<b>'.e((string) fetchusername($record->creator)).'</b>'
                        .(($created = LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')) !== '' ? '<br>'.$created : '')
                    )),
                TextColumn::make('editor')->label('Editor')->html()
                    ->state(fn (ExpenseMain $record) => (int) ($record->editor ?? 0) !== 0
                        ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                        : '-'),
                LegacyList::branchColumn(),
                LegacyList::attachmentColumn('expenses'),
                EInvoiceActions::statusColumn('expense'), // e-invoicing register (B2): Draft / Due soon / OVERDUE / Posted
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (ExpenseMain $record) => ChequeAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                // the printable voucher (cheque.print; somebody else's only with "documents of all users")
                LegacyList::printLink(fn (ExpenseMain $record) => route('admin.print.cheque', ['id' => $record->id]))
                    ->tooltip('Print voucher')
                    ->visible(fn (ExpenseMain $record) => MoneyVoucher::canPrint('cheque.print', $record->creator)),
                ViewAction::make()->color('info')
                    ->disabled(fn (ExpenseMain $record) => self::locked($record))
                    ->tooltip(fn (ExpenseMain $record) => self::lockedTooltip($record)),
                EditAction::make()->color('warning')
                    ->hidden(fn (ExpenseMain $record) => PostedDocument::rowPosted($record)) // e-invoicing: posted is final
                    ->disabled(fn (ExpenseMain $record) => self::locked($record))
                    ->tooltip(fn (ExpenseMain $record) => self::lockedTooltip($record)),
                LegacyList::deleteAction(LegacyDeleter::EXPENSE, 'cheque')
                    ->disabled(fn (ExpenseMain $record) => self::locked($record))
                    ->tooltip(fn (ExpenseMain $record) => self::lockedTooltip($record)),
            ]);
    }
}
