<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\JournalAudits\JournalAuditResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\JournalEntryService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PurchaseFixingPremium;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Journal" (legacy viewjournal.php) of a whole general journal entry: the header
 * facts, then the lines (Account / party | Debit | Credit) with their totals — account and party
 * names open their statements — and the base-currency total when the entry is in another currency.
 *
 * Any row id of an entry opens the entry (resolveRecord(): the first row = the Journal #), so a link
 * from the daily report / Find Transactions to a later row lands on its entry.
 * The legacy page had no branch check, no print page and no attachments.
 */
class ViewJournal extends ViewRecord
{
    protected static string $resource = JournalResource::class;

    /** JournalEntryService::load() of the record, once per request. */
    protected ?array $entryCache = null;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewjournal', 'viewjournals']);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);
    }

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord(app(JournalEntryService::class)->entryKey($key) ?? $key);
    }

    public function entry(): array
    {
        return $this->entryCache ??= (app(JournalEntryService::class)->load($this->getRecord()->getKey()) ?? []);
    }

    protected function lockedYear(): ?int
    {
        return $this->entry()['locked_year'] ?? null;
    }

    /** The Fixing & Premium voucher whose premium this is (changed only with the voucher), or null. */
    protected function purchaseFixing(): ?int
    {
        return $this->entry()['purchase_fixing_id'] ?? null;
    }

    /** Edit / Delete are refused: the Corporate Tax provision, or a Fixing & Premium premium. */
    protected function locked(): bool
    {
        return $this->lockedYear() !== null || $this->purchaseFixing() !== null;
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Journal #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            // the printable journal voucher (journal.print)
            DocumentViewActions::print(route('admin.print.journal', ['id' => $this->getRecord()->getKey()])),
            // the Corporate Tax provision journal is changed only from the Corporate Tax page
            EditAction::make()->color('warning')
                ->hidden(fn () => $this->locked()),
            LegacyList::deleteAction(LegacyDeleter::JOURNAL, 'journal')
                ->modalDescription('This removes every debit and credit line of the entry from the ledgers and reports. The change is kept in the audit log.')
                ->after(fn () => $this->redirect(JournalResource::getUrl('index')))
                ->hidden(fn () => $this->locked()),
            // the premium of a Fixing & Premium voucher is changed only with the voucher
            Action::make('purchaseFixing')
                ->label(fn () => PurchaseFixingPremium::lockBadge((int) $this->purchaseFixing()))
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('gray')
                ->tooltip(fn () => PurchaseFixingPremium::lockMessage((int) $this->purchaseFixing()))
                ->url(fn () => PurchaseFixingPremium::voucherUrl((int) $this->purchaseFixing(), panel: true))
                ->visible(fn () => $this->purchaseFixing() !== null),
            Action::make('corporateTax')
                ->label(fn () => CorporateTaxService::lockBadge((int) $this->lockedYear()))
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('gray')
                ->tooltip(fn () => CorporateTaxService::lockMessage((int) $this->lockedYear()))
                ->url(fn () => CorporateTax::getUrl(['year' => $this->lockedYear()]))
                ->visible(fn () => $this->lockedYear() !== null),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => JournalAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        $entry = fn (): array => $this->entry();
        $money = fn ($v, $currency = null) => DocumentViewActions::money($v, $currency ?? ($entry()['currency'] ?? 1));
        $base = fn (): bool => (int) ($entry()['currency'] ?? 1) !== 1;
        $difference = fn (): float => round(abs(($entry()['total_debit'] ?? 0) - ($entry()['total_credit'] ?? 0)), (int) cfg('amount_accuracy'));

        // the same sections as View Cheque / View Bill: the document, its lines table, Totals, Record
        return $schema
            ->columns(1)
            ->components([
                Section::make('Journal')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('entry_no')->label('Journal #')->weight('bold')
                            ->state(fn () => (string) ($entry()['entry_no'] ?? '')),
                        TextEntry::make('entry_date')->label('Date')
                            ->state(fn () => DocumentViewActions::date($entry()['date'] ?? null)),
                        TextEntry::make('entry_currency')->label('Currency')
                            ->state(fn () => $entry()['currency_abb'] ?? ''),
                        TextEntry::make('entry_memo')->label('Memo')->placeholder('-')
                            ->state(fn () => $entry()['memo'] ?? '')
                            ->columnSpan(2),
                    ]),

                Section::make('Lines')
                    ->components([
                        RepeatableEntry::make('entry_lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lineRows())
                            ->placeholder('No lines.')
                            ->table([
                                TableColumn::make('Account / Party')->width('60%'),
                                TableColumn::make('Debit')->alignment(Alignment::End),
                                TableColumn::make('Credit')->alignment(Alignment::End),
                            ])
                            ->schema([
                                // the account / party opens its statement when the user may see it
                                TextEntry::make('account')->hiddenLabel()->html()
                                    ->url(fn (TextEntry $component) => data_get($component->getContainer()->getConstantState(), 'url'))
                                    ->color(fn (TextEntry $component) => data_get($component->getContainer()->getConstantState(), 'url') ? 'primary' : null),
                                TextEntry::make('debit')->hiddenLabel()->alignEnd()->placeholder('-'),
                                TextEntry::make('credit')->hiddenLabel()->alignEnd()->placeholder('-'),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 3])
                    ->components([
                        TextEntry::make('total_debit')->label('Total debit')->weight('bold')
                            ->state(fn () => $money($entry()['total_debit'] ?? 0)),
                        TextEntry::make('total_credit')->label('Total credit')->weight('bold')
                            ->state(fn () => $money($entry()['total_credit'] ?? 0)),
                        TextEntry::make('balance')->label('Status')->badge()
                            ->state(fn () => $difference() == 0 ? 'Balanced' : 'Difference '.$money($difference()))
                            ->color(fn () => $difference() == 0 ? 'success' : 'warning'),
                        TextEntry::make('base_total')->label('Base-currency total')->weight('bold')
                            ->state(fn () => $money($entry()['base_total'] ?? 0, 1))
                            ->visible($base),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        // the legacy page kept the exchange rate in a display:none block
                        TextEntry::make('entry_rate')->label('Exchange Rate')
                            ->state(fn () => number_format((float) ($entry()['exchangerate'] ?? 1), TransactionMath::exchangeRateAccuracy())),
                        TextEntry::make('entry_branch')->label('Branch')
                            ->state(fn () => $entry()['branch_name'] ?? ''),
                        TextEntry::make('entry_creator')->label('Creator')->html()
                            ->state(fn () => new HtmlString('<b>'.e(($entry()['creator_name'] ?? '') ?: '-').'</b>'
                                .(($created = LegacyList::fmtDate($entry()['created_at'] ?? null, 'd/m/Y h:i A')) !== '' ? '<br>'.$created : ''))),
                        TextEntry::make('entry_editor')->label('Editor')->html()
                            ->state(fn () => ($entry()['editor_name'] ?? '') !== ''
                                ? new HtmlString('<b>'.e($entry()['editor_name']).'</b><br>'.LegacyList::fmtDate($entry()['edited_at'] ?? null, 'd/m/Y h:i A'))
                                : '-'),
                    ]),
            ]);
    }

    /** The entry's lines as table rows: the account / party (and its statement url), debit, credit. */
    protected function lineRows(): array
    {
        $entry = $this->entry();
        $cell = fn (float $v) => $v > 0 ? DocumentViewActions::money($v, $entry['currency'] ?? 1) : null;

        return array_map(fn (array $line) => [
            'account' => new HtmlString($line['is_party'] ? '<b>Party > </b>'.e((string) fetchpartyname($line['id'])) : LegacyList::accountPath($line['id'], withBranch: true)),
            'url' => $this->statementUrl($line),
            'debit' => $cell((float) $line['debit']),
            'credit' => $cell((float) $line['credit']),
        ], $entry['lines'] ?? []);
    }

    /** The party / account statement of a line, when the user may open it. */
    protected function statementUrl(array $line): ?string
    {
        if ($line['is_party']) {
            return PartyStatement::canAccess() ? PartyStatement::getUrl().'?party='.(int) $line['id'] : null;
        }

        return AccountStatement::canAccess() ? AccountStatement::getUrl().'?account='.(int) $line['id'] : null;
    }
}
