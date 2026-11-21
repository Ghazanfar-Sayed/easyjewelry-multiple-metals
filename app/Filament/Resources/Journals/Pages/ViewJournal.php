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
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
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

    public function getTitle(): string|Htmlable
    {
        return 'General journal entry #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            // the Corporate Tax provision journal is changed only from the Corporate Tax page
            EditAction::make()->color('warning')
                ->hidden(fn () => $this->lockedYear() !== null),
            LegacyList::deleteAction(LegacyDeleter::JOURNAL, 'journal')
                ->modalDescription('This removes every debit and credit line of the entry from the ledgers and reports. The change is kept in the audit log.')
                ->after(fn () => $this->redirect(JournalResource::getUrl('index')))
                ->hidden(fn () => $this->lockedYear() !== null),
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
        $acc = (int) cfg('amount_accuracy');
        $money = fn ($v) => number_format((float) $v, $acc);
        $base = fn (): bool => (int) ($entry()['currency'] ?? 1) !== 1;

        return $schema
            ->columns(1)
            ->components([
                Section::make('General journal entry')
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->components([
                        TextEntry::make('entry_no')->label('Journal #')->weight(FontWeight::Bold)
                            ->state(fn () => '#'.($entry()['entry_no'] ?? '')),
                        TextEntry::make('entry_date')->label('Date')
                            ->state(fn () => DocumentViewActions::date($entry()['date'] ?? null)),
                        TextEntry::make('entry_branch')->label('Branch')
                            ->state(fn () => $entry()['branch_name'] ?? ''),
                        TextEntry::make('entry_currency')->label('Currency')
                            ->state(fn () => $entry()['currency_abb'] ?? '')
                            ->helperText(fn () => $base()
                                ? 'Rate '.number_format((float) ($entry()['exchangerate'] ?? 1), TransactionMath::exchangeRateAccuracy()).' to '.fetchcurrencyabb(1)
                                : null),
                        TextEntry::make('entry_memo')->label('Memo / description')->placeholder('-')
                            ->state(fn () => $entry()['memo'] ?? '')
                            ->columnSpanFull(),
                        TextEntry::make('entry_creator')->label('Created by')
                            ->state(fn () => ($entry()['creator_name'] ?? '') ?: '-')
                            ->helperText(fn () => LegacyList::fmtDate($entry()['created_at'] ?? null, 'd/m/Y h:i A')),
                        TextEntry::make('entry_editor')->label('Last edited by')
                            ->state(fn () => ($entry()['editor_name'] ?? '') ?: '-')
                            ->helperText(fn () => ($entry()['edited_at'] ?? null) ? LegacyList::fmtDate($entry()['edited_at'], 'd/m/Y h:i A') : 'Never edited'),
                    ]),

                Section::make('Lines')
                    ->description(fn () => 'Amounts in '.($entry()['currency_abb'] ?? '').'. Select an account or a party to open its statement.')
                    ->components([
                        RepeatableEntry::make('entry_lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lineRows())
                            ->placeholder('No lines.')
                            ->table([
                                TableColumn::make('Account / party'),
                                TableColumn::make('Debit')->alignment(Alignment::End)->width('12rem'),
                                TableColumn::make('Credit')->alignment(Alignment::End)->width('12rem'),
                            ])
                            ->schema([
                                // labels show only when the table stacks on a narrow screen
                                TextEntry::make('account')->label('Account / party')->html(),
                                TextEntry::make('debit')->label('Debit')->alignEnd()->html(),
                                TextEntry::make('credit')->label('Credit')->alignEnd()->html(),
                            ]),

                        Flex::make([
                            Text::make(fn () => 'Debit  '.$money($entry()['total_debit'] ?? 0).' '.($entry()['currency_abb'] ?? ''))
                                ->weight(FontWeight::SemiBold)->grow(false),
                            Text::make(fn () => 'Credit  '.$money($entry()['total_credit'] ?? 0).' '.($entry()['currency_abb'] ?? ''))
                                ->weight(FontWeight::SemiBold)->grow(false),
                            Text::make(fn () => round(abs(($entry()['total_debit'] ?? 0) - ($entry()['total_credit'] ?? 0)), $acc) == 0
                                ? 'Balanced'
                                : 'Difference '.$money(abs(($entry()['total_debit'] ?? 0) - ($entry()['total_credit'] ?? 0))))
                                ->badge()
                                ->color(fn () => round(abs(($entry()['total_debit'] ?? 0) - ($entry()['total_credit'] ?? 0)), $acc) == 0 ? 'success' : 'warning')
                                ->grow(false),
                        ])->from('sm'),

                        Text::make(fn () => 'Base-currency total: '.$money($entry()['base_total'] ?? 0).' '.fetchcurrencyabb(1))
                            ->weight(FontWeight::Bold)
                            ->visible($base),
                    ]),
            ]);
    }

    /** The entry's lines as table rows (account / party linked to its statement), then a Total row. */
    protected function lineRows(): array
    {
        $entry = $this->entry();
        $acc = (int) cfg('amount_accuracy');
        $abb = e($entry['currency_abb'] ?? '');
        $cell = fn (float $v) => $v > 0 ? number_format($v, $acc).' <span class="text-gray-500">'.$abb.'</span>' : '';

        $rows = [];
        foreach ($entry['lines'] ?? [] as $line) {
            $rows[] = [
                'account' => new HtmlString($this->sideLink($line)),
                'debit' => new HtmlString($cell((float) $line['debit'])),
                'credit' => new HtmlString($cell((float) $line['credit'])),
            ];
        }
        if ($rows !== []) {
            $rows[] = [
                'account' => new HtmlString('<b>Total</b>'),
                'debit' => new HtmlString('<b>'.$cell((float) ($entry['total_debit'] ?? 0)).'</b>'),
                'credit' => new HtmlString('<b>'.$cell((float) ($entry['total_credit'] ?? 0)).'</b>'),
            ];
        }

        return $rows;
    }

    /** "Type > [Sub > ] Account (Branch)" or "Party > name", linked to its statement when the user may open it. */
    protected function sideLink(array $line): string
    {
        if ($line['is_party']) {
            $html = '<b>Party > </b>'.e((string) fetchpartyname($line['id']));
            $url = PartyStatement::canAccess() ? PartyStatement::getUrl().'?party='.(int) $line['id'] : null;
        } else {
            $html = LegacyList::accountPath($line['id'], withBranch: true);
            $url = AccountStatement::canAccess() ? AccountStatement::getUrl().'?account='.(int) $line['id'] : null;
        }

        return $url
            ? '<a href="'.e($url).'" style="color: var(--primary-500); text-decoration: underline; text-decoration-style: dotted; text-underline-offset: 3px">'.$html.'</a>'
            : $html;
    }
}
