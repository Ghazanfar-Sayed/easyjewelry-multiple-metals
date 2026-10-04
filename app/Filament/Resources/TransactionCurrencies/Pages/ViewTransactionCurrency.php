<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Resources\TransactionCurrencies\Schemas\TransactionCurrencyForm;
use App\Filament\Resources\TransactionCurrencies\Tables\TransactionCurrenciesTable;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Models\TransactionCurrency;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Transaction" (legacy viewtransactionc.php, ViewtransactioncController).
 *
 * Same figures as the legacy card: transaction number / ref, Pay-Receive type, method, date, party
 * (party 0 = "Federal Tax Authority"), currency, memo, cheque date / number (only filled for the
 * cheque method, the legacy 1970-01-01 sentinel shown as empty), bank and amount.
 * The branch name the legacy card printed top right is the page subheading.
 */
class ViewTransactionCurrency extends ViewRecord
{
    protected static string $resource = TransactionCurrencyResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewtransactionc', 'viewtransactionsc']);
    }

    /** validatepermission($sessionbranch, $branch) of the legacy page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Transaction #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $locked = TransactionCurrenciesTable::linked($record);

        return [
            // The panel's own print sheet for voucherc.php (routes/filament-print.php); the classic
            // /voucherc?id= page is untouched and still reachable.
            DocumentViewActions::print(url('/admin/print/voucher-currency/'.$record->getKey()))
                ->disabled($locked)
                ->tooltip(TransactionCurrenciesTable::lockedTooltip($record)),
            EditAction::make()->color('warning')
                ->disabled($locked)
                ->tooltip(TransactionCurrenciesTable::lockedTooltip($record)),
            DocumentViewActions::attachments(5, $record->getKey(), url('/viewtransactionsc')),
            \Filament\Actions\Action::make('log')
                ->label('Audit Log')
                ->icon(\Filament\Support\Icons\Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => \App\Filament\Resources\TransactionCurrencyAudits\TransactionCurrencyAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Transaction')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Transaction #')->weight('bold'),

                        TextEntry::make('transactionrefnumber')->label('Transaction Ref')->placeholder('-'),

                        TextEntry::make('type')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => TransactionCurrencyForm::TYPES[(int) $state] ?? '')
                            ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success'),

                        TextEntry::make('method')->label('Method')
                            ->formatStateUsing(fn ($state) => TransactionCurrenciesTable::METHODS[(int) $state] ?? ''),

                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),

                        TextEntry::make('party')->label('Party')
                            ->state(fn (TransactionCurrency $record) => (int) $record->party === 0
                                ? 'Federal Tax Authority'
                                : fetchpartyname($record->party)),

                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (TransactionCurrency $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('amount')->label('Amount')->weight('bold')
                            ->state(fn (TransactionCurrency $record) => DocumentViewActions::money($record->amount, $record->currency)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),

                        TextEntry::make('chequedate')->label('Cheque Date')->placeholder('-')
                            ->state(fn (TransactionCurrency $record) => DocumentViewActions::date($record->chequedate, treatEpochAsEmpty: true) ?: null),

                        TextEntry::make('chequenumber')->label('Cheque #')->placeholder('-'),

                        TextEntry::make('bank_account')->label('Bank')->html()->columnSpan(2)
                            ->state(fn (TransactionCurrency $record) => new HtmlString(
                                LegacyList::accountPath($record->bank_account, withCurrency: true)
                            )),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (TransactionCurrency $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (TransactionCurrency $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (TransactionCurrency $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (TransactionCurrency $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}
