<?php

namespace App\Filament\Resources\Schemes\Pages;

use App\Filament\Resources\Schemes\Actions\ParticipantActions;
use App\Filament\Resources\Schemes\SchemeResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyOptions;
use App\Models\SchemeDetail;
use App\Models\TransactionCurrency;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * schemeparticipantdetail.php?id=&party=&participant=: the payments of one
 * participant with their due dates (start date + n months), delete of the last
 * payment (ajaxdelete 24), Add Payment, Close and Open.
 */
class SchemeParticipantPayments extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = SchemeResource::class;

    protected static ?string $title = 'Scheme Participant';

    protected string $view = 'filament.pages.table-page';

    public SchemeDetail $detail;

    public function mount(int|string $record, int|string $participant): void
    {
        $this->record = $this->resolveRecord($record);

        // legacy: validatepermission($pdo, $sessionbranch, $rowscheme->branch)
        validatepermission(Legacy::sessionBranch(), $this->record->branch);

        $this->detail = SchemeDetail::query()
            ->where('scheme_id', $this->record->id)
            ->findOrFail((int) $participant);
    }

    public function getBreadcrumbs(): array
    {
        return [
            SchemeResource::getUrl('index') => SchemeResource::getBreadcrumb(),
            SchemeResource::getUrl('participants', ['record' => $this->getRecord()]) => 'Participants',
            '#' => 'Participant #'.$this->detail->count_id,
        ];
    }

    public function getSubheading(): ?string
    {
        $scheme = $this->getRecord();

        return $scheme->name.' : '.$this->detail->count_id.' : '.fetchpartyname($this->detail->party);
    }

    protected function closed(): bool
    {
        return (int) $this->detail->refresh()->status === 1;
    }

    /** The last row of the legacy list (payments ordered by date): the only one with a delete button. */
    protected function lastPaymentId(): int
    {
        return (int) TransactionCurrency::query()
            ->where('schemedetailsidpaid', $this->detail->id)
            ->orderByDesc('date')->orderByDesc('id')
            ->value('id');
    }

    protected function getHeaderActions(): array
    {
        $scheme = $this->getRecord();

        return [
            ParticipantActions::addPayment($scheme, $this->detail),
            ParticipantActions::close($scheme, $this->detail),
            ParticipantActions::reopen($this->detail),
            Action::make('back')
                ->label('Participants')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(SchemeResource::getUrl('participants', ['record' => $scheme])),
        ];
    }

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);
        $scheme = $this->getRecord();
        $start = strtotime((string) $scheme->startdate) ?: 0;

        return $table
            ->query(fn () => TransactionCurrency::query()->where('schemedetailsidpaid', $this->detail->id))
            ->defaultSort('date')
            ->striped()
            ->paginated(false)
            ->description(function () use ($scheme, $start) {
                $count = TransactionCurrency::query()->where('schemedetailsidpaid', $this->detail->id)->count();
                if ($count >= (int) $scheme->period) {
                    return 'All '.$scheme->period.' instalments received.';
                }

                return new HtmlString('Instalment '.($count + 1).' of '.$scheme->period.' due on <b>'.date('d/M/Y', strtotime('+'.$count.' months', $start)).'</b>');
            })
            ->columns([
                TextColumn::make('index')->label('#')->weight('bold')->rowIndex(),
                TextColumn::make('due_date')->label('Due Date')->weight('bold')->color('danger')
                    ->state(fn ($rowLoop) => date('d/M/Y', strtotime('+'.$rowLoop->index.' months', $start))),
                LegacyList::dateColumn('date', 'Payment Date'),
                TextColumn::make('amount')->label('Amount')->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('method')->label('Method')
                    ->formatStateUsing(fn ($state) => LegacyOptions::methodName($state)),
                TextColumn::make('bank_account')->label('Bank')
                    ->state(fn (TransactionCurrency $record) => fetchaccountname($record->bank_account)),
                LegacyList::userColumn('creator', 'Creator'),
            ])
            ->recordActions([
                // Legacy only offered delete on the last payment, disabled once the participant is closed.
                LegacyList::deleteAction(LegacyDeleter::TRANSACTION_CURRENCY, 'payment')
                    ->visible(fn (TransactionCurrency $record) => (int) $record->id === $this->lastPaymentId())
                    ->disabled(fn () => $this->closed()),
            ]);
    }
}
