<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LoanMath;
use App\Models\Loan;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Loan > View Loans" (legacy viewloans.php) with the "Closed Loans" tab
 * (legacy closedloans.php).
 *
 * Legacy rules reproduced:
 *  - no branch scoping (tbl_loan has no branch column);
 *  - bank 0 = "Opening", otherwise the account name;
 *  - due date = date + duration months; interest = amount x (mir/100 x duration);
 *  - interest balance = interest - repayments of type 2; loan balance = amount - repayments of type 1;
 *  - Close = modalcloseloan (end_date + status 1); Open = ajaxopenloan (status 0);
 *  - Delete (ajaxdelete 29) disabled when closed or any repayment exists;
 *  - closed tab: closing date, closing amount (amount - all repayments) and
 *    interest received (all repayments - amount) with the total interest received.
 *
 * Added with the metal types, for a branch that trades more than one metal only: a Metal column (the
 * collateral item's metal) and a Metal filter (the metals the branch trades, Metal::whereItemMetal()).
 */
class LoansTable
{
    /** [repaid loan (type 1), repaid interest (type 2), all repayments] */
    public static function paid(Loan $loan): array
    {
        $rows = DB::table('tbl_loan_repayment')->where('loan_id', $loan->id)
            ->selectRaw('type, sum(amount) as total')->groupBy('type')->pluck('total', 'type');

        $loanPaid = (float) ($rows[1] ?? 0);
        $interestPaid = (float) ($rows[2] ?? 0);

        return [$loanPaid, $interestPaid, (float) $rows->sum()];
    }

    public static function deleteLocked(Loan $loan): bool
    {
        [$loanPaid, $interestPaid] = self::paid($loan);

        return (int) $loan->status === 1 || $loanPaid > 0 || $interestPaid > 0;
    }

    /** closedloans.php footer: sum of (all repayments - amount) over closed loans. */
    public static function totalInterestReceived(): float
    {
        $total = 0.0;
        foreach (Loan::query()->where('status', 1)->get() as $loan) {
            $total += self::paid($loan)[2] - (float) $loan->amount;
        }

        return $total;
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $weightAccuracy = (int) cfg('weight_accuracy');
        $currency = (string) fetchcurrencyabb(1);
        $closedTab = fn ($livewire) => ($livewire->activeTab ?? null) === 'closed';

        return $table
            ->defaultSort('id', 'desc')
            ->striped()
            ->description(function ($livewire) use ($closedTab, $amountAccuracy, $currency) {
                if (! $closedTab($livewire)) {
                    return null;
                }

                return new HtmlString('Total interest received: <b>'.number_format(self::totalInterestReceived(), $amountAccuracy).' '.e($currency).'</b>');
            })
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Loan #')->sortable()->searchable()->weight('bold'),
                TextColumn::make('loanrefnumber')->label('Loan Ref')->searchable(),
                LegacyList::partyColumn(),
                TextColumn::make('item')->label('Item')
                    ->state(fn (Loan $record) => fetchitemcode($record->item_id)),
                TextColumn::make('metal')->label('Metal')
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch()))
                    ->state(fn (Loan $record) => Metal::label(Metal::ofItem($record->item_id))),
                TextColumn::make('quantity')->label('Quantity')
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Pc(s)</b>'))->html(),
                LegacyList::weightColumn('gweight', 'G.Weight'),
                LegacyList::weightColumn('pweight', 'P.Weight'),
                TextColumn::make('bank')->label('Bank')
                    ->state(fn (Loan $record) => (int) $record->bank === 0 ? 'Opening' : fetchaccountname($record->bank)),
                TextColumn::make('amount')->label('Amount')->sortable()->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('duration')->label('Duration')
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Month(s)</b>'))->html(),
                TextColumn::make('mir')->label('MIR')
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>%</b>'))->html(),
                LegacyList::userColumn('creator', 'Creator'),
                TextColumn::make('duedate')->label('Due Date')->weight('bold')->color('danger')
                    ->state(function (Loan $record) {
                        $ts = LoanMath::dueDate($record->date, $record->duration);

                        return $ts ? date('d/M/Y', $ts) : '';
                    }),
                TextColumn::make('interest')->label('Interest')->color('success')->html()
                    ->state(fn (Loan $record) => LegacyList::amount(LoanMath::interest($record->amount, $record->mir, $record->duration), $amountAccuracy, $currency)),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Closed' : 'Open')
                    ->color(fn ($state) => (int) $state === 1 ? 'success' : 'primary'),
                TextColumn::make('interest_balance')->label('Interest Balance')->html()
                    ->state(fn (Loan $record) => LegacyList::amount(LoanMath::interest($record->amount, $record->mir, $record->duration) - self::paid($record)[1], $amountAccuracy, $currency)),
                TextColumn::make('loan_balance')->label('Loan Balance')->html()
                    ->state(fn (Loan $record) => LegacyList::amount((float) $record->amount - self::paid($record)[0], $amountAccuracy, $currency)),

                // closedloans.php only
                TextColumn::make('end_date')->label('Closing Date')->weight('bold')->color('danger')->sortable()
                    ->formatStateUsing(fn ($state) => LegacyList::fmtDate($state))
                    ->visible($closedTab),
                TextColumn::make('closing_amount')->label('Closing Amount')->html()
                    ->state(fn (Loan $record) => LegacyList::amount((float) $record->amount - self::paid($record)[2], $amountAccuracy, $currency))
                    ->visible($closedTab),
                TextColumn::make('interest_received')->label('Interest Received')->html()
                    ->state(fn (Loan $record) => LegacyList::amount(self::paid($record)[2] - (float) $record->amount, $amountAccuracy, $currency))
                    ->visible($closedTab),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
                SelectFilter::make('status')->label('Status')->options([0 => 'Open', 1 => 'Closed']),
                // the loans whose collateral item is of that metal (only the metals the branch trades)
                SelectFilter::make('metal')
                    ->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch()))
                    ->query(function (Builder $query, array $data) {
                        if (($metal = MetalDocumentSplit::pick($data['value'] ?? null, Legacy::sessionBranch())) !== null) {
                            Metal::whereItemMetal($query->getQuery(), $metal, 'tbl_loan.item_id');
                        }
                    }),
            ])
            ->recordActions([
                Action::make('repayments')
                    ->label('Repayments')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (Loan $record) => LoanResource::getUrl('repayments', ['record' => $record])),
                EditAction::make(),
                Action::make('close')
                    ->authorize(fn () => LoanResource::permits('edit'))
                    ->label('Close')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('success')
                    ->visible(fn (Loan $record) => (int) $record->status !== 1)
                    ->modalHeading('Close Loan')
                    ->modalSubmitActionLabel('Close')
                    ->modalWidth('md')
                    ->schema([
                        DatePicker::make('end_date')->label('Date')->native(false)->displayFormat('d/m/Y')->default(date('Y-m-d'))->required(),
                    ])
                    ->action(function (Loan $record, array $data) {
                        // modals/modalcloseloan.php (closeloan)
                        DB::table('tbl_loan')->where('id', $record->id)->update([
                            'end_date' => todbdate($data['end_date'] ?? null, '1970-01-01'),
                            'status' => 1,
                        ]);
                        Notification::make()->success()->title('Loan closed')->send();
                    }),
                Action::make('reopen')
                    ->authorize(fn () => LoanResource::permits('edit'))
                    ->label('Open')
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('primary')
                    ->visible(fn (Loan $record) => (int) $record->status === 1)
                    ->requiresConfirmation()
                    ->modalHeading('Are you sure?')
                    ->modalDescription('You want to open the loan back !')
                    ->action(function (Loan $record) {
                        // ajax/ajaxopenloan.php
                        DB::table('tbl_loan')->where('id', $record->id)->update(['status' => 0]);
                        Notification::make()->success()->title('Loan opened')->send();
                    }),
                LegacyActions::deleteAction(LegacyDeleter::LOAN, 'loan')
                    ->disabled(fn (Loan $record) => self::deleteLocked($record))
                    ->tooltip(fn (Loan $record) => self::deleteLocked($record) ? 'Closed or repaid loans cannot be deleted' : null),
            ]);
    }
}
