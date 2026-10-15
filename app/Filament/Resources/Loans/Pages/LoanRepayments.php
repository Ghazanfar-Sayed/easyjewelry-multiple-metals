<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Models\LoanRepayment;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * viewloanrepayments.php?id= + modals/modalenterloanrepayment.php:
 * the repayments of one loan, "Receive Loan Repayment" and delete (ajaxdelete 30),
 * both disabled once the loan is closed.
 */
class LoanRepayments extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = LoanResource::class;

    protected static ?string $title = 'Loan Repayments';

    protected string $view = 'filament.pages.table-page';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getBreadcrumb(): string
    {
        return 'Repayments';
    }

    public function getSubheading(): ?string
    {
        $loan = $this->getRecord();

        return 'Loan #'.$loan->id.' : '.fetchpartyname($loan->party);
    }

    protected function closed(): bool
    {
        return (int) $this->getRecord()->status === 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('receive')
                ->authorize(fn () => LoanResource::permits('edit'))
                ->label('Receive Loan Repayment')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('warning')
                ->disabled(fn () => $this->closed())
                ->modalHeading('Receive Loan Repayment')
                ->modalSubmitActionLabel('Save')
                ->modalWidth('2xl')
                ->schema([
                    LegacyActions::datePicker('loanrepaymentdate', 'Date'),
                    LegacyActions::methodSelect('loanrepaymentmethod', 'Method'),
                    Select::make('loanrepaymenttype')->label('Type')
                        ->options([1 => 'Loan', 2 => 'Interest'])
                        ->placeholder('Select Type')
                        ->required(),
                    LegacyActions::bankSelect(1, 'loanrepaymentbank', 'Bank'),
                    LegacyActions::amountInput('loanrepaymentamount', 'Amount'),
                    ClosingDateFields::passwordField(),
                ])
                ->action(function (array $data, Action $action) {
                    if (! ClosingDateFields::authorize(ClosingDate::at($data['loanrepaymentdate'] ?? null), $data['closing_password'] ?? null)) {
                        $action->halt();
                    }
                    // ModalenterloanrepaymentController::store
                    DB::table('tbl_loan_repayment')->insert([
                        'date' => todbdate($data['loanrepaymentdate'] ?? null, '1970-01-01'),
                        'loan_id' => $this->getRecord()->id,
                        'type' => (int) $data['loanrepaymenttype'],
                        'method' => (int) $data['loanrepaymentmethod'],
                        'bank' => (int) $data['loanrepaymentbank'],
                        'amount' => (float) ($data['loanrepaymentamount'] ?? 0),
                        'creator' => Legacy::userId(),
                    ]);
                    Notification::make()->success()->title('Repayment saved')->send();
                }),
            Action::make('back')
                ->label('View Loans')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(LoanResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->query(fn () => LoanRepayment::query()->where('loan_id', $this->getRecord()->id))
            ->defaultSort('date')
            ->striped()
            ->paginated(false)
            ->columns([
                TextColumn::make('id')->label('#')->weight('bold'),
                LegacyList::dateColumn(),
                TextColumn::make('amount')->label('Amount')->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('type')->label('Type')
                    ->formatStateUsing(fn ($state) => match ((int) $state) { 1 => 'Loan', 2 => 'Interest', default => '' }),
                TextColumn::make('method')->label('Method')
                    ->formatStateUsing(fn ($state) => LegacyOptions::methodName($state)),
                TextColumn::make('bank')->label('Bank')
                    ->state(fn (LoanRepayment $record) => fetchaccountname($record->bank)),
                LegacyList::userColumn('creator', 'Creator'),
            ])
            ->recordActions([
                LegacyActions::deleteAction(LegacyDeleter::LOAN_REPAYMENT, 'repayment')
                    ->disabled(fn () => $this->closed()),
            ]);
    }
}
