<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\Schemas\TransactionCurrencyForm;
use App\Filament\Resources\TransactionCurrencies\Tables\TransactionCurrenciesTable;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionCurrencyAudits\TransactionCurrencyAuditResource;
use App\Filament\Support\InvoiceMath;
use App\Models\TransactionCurrency;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PaymentRate;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Transaction" (legacy viewtransactionc.php, ViewtransactioncController).
 *
 * Same figures as the legacy card: transaction number / ref, Pay-Receive type, method, date, party
 * (party 0 = "Federal Tax Authority"), currency, memo, cheque date / number (only filled for the
 * cheque method, the legacy 1970-01-01 sentinel shown as empty), bank and amount; PORT-ERA ADDITION:
 * the exchange rate the payment was made at (App\Support\PaymentRate).
 * The branch name the legacy card printed top right is the page subheading.
 *
 * A P2P (App\Support\CurrencyTransactionKind) shows its kind, From Party -> To Party and both amounts
 * (the From amount in the From party's currency, the To amount and the rate in the To party's), no
 * type, method, cheque or bank.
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
            TransactionCurrencyActions::edit(),
            DocumentViewActions::attachments(5, $record->getKey()),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => TransactionCurrencyAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** "1 USD = 3.6725 AED" of a P2P in two currencies (to_amount / amount), else null. */
    private static function p2pRateText(TransactionCurrency $record): ?string
    {
        $toCurrency = CurrencyTransactionKind::partyCurrency($record->to_party);
        if ($toCurrency === (int) $record->currency || ! ((float) $record->amount > 0)) {
            return null;
        }
        $rate = CurrencyTransactionKind::toAmountOf($record) / (float) $record->amount;

        return '1 '.fetchcurrencyabb($record->currency).' = '.rtrim(rtrim(number_format($rate, InvoiceMath::rateAccuracy(), '.', ''), '0'), '.').' '.fetchcurrencyabb($toCurrency);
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

                        TextEntry::make('kind')->label('Kind')->badge()
                            ->state(fn (TransactionCurrency $record) => CurrencyTransactionKind::OPTIONS[CurrencyTransactionKind::of($record)])
                            ->color(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record) ? 'info' : 'gray'),

                        TextEntry::make('type')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => TransactionCurrencyForm::TYPES[(int) $state] ?? '')
                            ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success')
                            ->visible(fn (TransactionCurrency $record) => ! CurrencyTransactionKind::isP2p($record)),

                        TextEntry::make('method')->label('Method')
                            ->formatStateUsing(fn ($state) => TransactionCurrenciesTable::METHODS[(int) $state] ?? '')
                            ->visible(fn (TransactionCurrency $record) => ! CurrencyTransactionKind::isP2p($record)),

                        TextEntry::make('date')->label('Date')
                            ->formatStateUsing(fn ($state) => DocumentViewActions::date($state)),

                        TextEntry::make('party')
                            ->label(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record) ? 'From Party' : 'Party')
                            ->state(fn (TransactionCurrency $record) => (int) $record->party === 0
                                ? 'Federal Tax Authority'
                                : fetchpartyname($record->party)),

                        TextEntry::make('to_party')->label('To Party')
                            ->state(fn (TransactionCurrency $record) => fetchpartyname($record->to_party))
                            ->visible(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record)),

                        TextEntry::make('currency')
                            ->label(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record) ? 'From Currency' : 'Currency')
                            ->state(fn (TransactionCurrency $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('amount')
                            ->label(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record) ? 'Amount (From)' : 'Amount')
                            ->weight('bold')
                            ->state(fn (TransactionCurrency $record) => DocumentViewActions::money($record->amount, $record->currency)),

                        TextEntry::make('to_amount')->label('To Amount')->weight('bold')
                            ->state(fn (TransactionCurrency $record) => DocumentViewActions::money(CurrencyTransactionKind::toAmountOf($record), CurrencyTransactionKind::partyCurrency($record->to_party)))
                            ->helperText(fn (TransactionCurrency $record) => self::p2pRateText($record))
                            ->visible(fn (TransactionCurrency $record) => CurrencyTransactionKind::isP2p($record)),

                        // the rate the payment was made at; today's for one saved before the rate was kept
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (TransactionCurrency $record) => PaymentRate::fieldValue($record->currency, $record->exchangerate))
                            ->helperText(fn (TransactionCurrency $record) => PaymentRate::isBase($record->currency)
                                ? null
                                : fetchcurrencyabb(1).' per 1 '.fetchcurrencyabb($record->currency).($record->exchangerate === null ? " (today's rate: saved before the rate was kept)" : '')),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),

                        TextEntry::make('chequedate')->label('Cheque Date')->placeholder('-')
                            ->visible(fn (TransactionCurrency $record) => ! CurrencyTransactionKind::isP2p($record))
                            ->state(fn (TransactionCurrency $record) => DocumentViewActions::date($record->chequedate, treatEpochAsEmpty: true) ?: null),

                        TextEntry::make('chequenumber')->label('Cheque #')->placeholder('-')
                            ->visible(fn (TransactionCurrency $record) => ! CurrencyTransactionKind::isP2p($record)),

                        TextEntry::make('bank_account')->label('Bank')->html()->columnSpan(2)
                            ->visible(fn (TransactionCurrency $record) => ! CurrencyTransactionKind::isP2p($record))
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
