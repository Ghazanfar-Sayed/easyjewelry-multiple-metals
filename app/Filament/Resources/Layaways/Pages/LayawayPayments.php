<?php

namespace App\Filament\Resources\Layaways\Pages;

use App\Filament\Resources\Layaways\LayawayResource;
use App\Filament\Resources\Layaways\Tables\LayawaysTable;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Models\TransactionCurrency;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * viewlayawaypayments.php?id= + modals/modalenterlayawaypayment.php: the
 * payments of one layaway; "Receive Payment" and delete (ajaxdelete 24) are
 * disabled once the barcode has been invoiced (available = 1).
 */
class LayawayPayments extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = LayawayResource::class;

    protected static ?string $title = 'Layaway Payments';

    protected string $view = 'filament.pages.table-page';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        // legacy: validatepermission($pdo, $sessionbranch, $rowlayaway->branch)
        validatepermission(Legacy::sessionBranch(), $this->record->branch);
    }

    public function getBreadcrumb(): string
    {
        return 'Payments';
    }

    public function getSubheading(): ?string
    {
        $layaway = $this->getRecord();

        return 'Layaway #'.$layaway->id.' : '.fetchpartyname($layaway->party).' : '.(LayawaysTable::barcode($layaway)->barcode ?? $layaway->item_details_id);
    }

    protected function sold(): bool
    {
        return LayawaysTable::sold($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $layaway = $this->getRecord();

        return [
            Action::make('receive')
                ->authorize(fn () => LayawayResource::permits('edit'))
                ->label('Receive Payment')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('warning')
                ->disabled(fn () => $this->sold())
                ->modalHeading('Receive Layaway Payment')
                ->modalSubmitActionLabel('Save')
                ->modalWidth('2xl')
                ->schema([
                    LegacyActions::datePicker('layawaypaymentdate', 'Date', LegacyOptions::dateReadOnly()),
                    LegacyActions::methodSelect('layawaypaymentmethod', 'Method'),
                    LegacyActions::bankSelect($layaway->branch, 'layawaypaymentbank', 'Bank'),
                    LegacyActions::amountInput('layawaypaymentamount', 'Amount'),
                    ClosingDateFields::passwordField(),
                ])
                ->action(function (array $data, Action $action) use ($layaway) {
                    if (! ClosingDateFields::authorize(ClosingDate::at($data['layawaypaymentdate'] ?? null, $layaway->branch), $data['closing_password'] ?? null)) {
                        $action->halt();
                    }
                    // ModalenterlayawaypaymentController::store
                    $memo = 'Layaway #'.$layaway->id.' Item '.$layaway->item_details_id;

                    DB::table('tbl_transaction_currency')->insert([
                        'type' => 2,
                        'date' => todbdate($data['layawaypaymentdate'] ?? null, '1970-01-01'),
                        'party' => $layaway->party,
                        'currency' => 1,
                        'memo' => $memo,
                        'transactionrefnumber' => $memo,
                        'bank_account' => (int) $data['layawaypaymentbank'],
                        'method' => (int) $data['layawaypaymentmethod'],
                        'amount' => (float) ($data['layawaypaymentamount'] ?? 0),
                        'layawayidpaid' => $layaway->id,
                        'creator' => Legacy::userId(),
                        'branch' => $layaway->branch,
                    ]);
                    Notification::make()->success()->title('Payment saved')->send();
                }),
            Action::make('back')
                ->label('View Layaways')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(LayawayResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->query(fn () => TransactionCurrency::query()->where('layawayidpaid', $this->getRecord()->id))
            ->defaultSort('date')
            ->striped()
            ->paginated(false)
            ->columns([
                TextColumn::make('id')->label('#')->weight('bold'),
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
                LegacyList::deleteAction(LegacyDeleter::TRANSACTION_CURRENCY, 'payment')
                    ->disabled(fn () => $this->sold()),
            ]);
    }
}
