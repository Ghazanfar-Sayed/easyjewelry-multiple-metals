<?php

namespace App\Filament\Resources\Journals\Tables;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\JournalAudits\JournalAuditResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\Journal;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\JournalEntryService;
use App\Support\Legacy;
use App\Support\PurchaseFixingPremium;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\HtmlString;

/**
 * "Journals > View Journals" (legacy viewjournals.php) as a register of general journal ENTRIES:
 * one row per entry (its first row, entry key = id — JournalEntryService::ENTRY_KEY_SQL), with the
 * entry's total (sum of its rows), its number of account postings (lines) and its base-currency total
 * as subselects. A legacy one-row journal is an entry of two postings.
 *
 * Legacy rules kept: rows scoped by branch, newest date first; creator / editor with their
 * timestamps; delete = ajaxdelete type 37 (LegacyDeleter: the whole entry); the Corporate Tax
 * provision journal has no Edit / Delete and shows "Locked: Corporate Tax FY …".
 * QuickBooks-style additions: this month by default, filters by account / party (any line of the
 * entry) and currency, search by memo, Journal # or account / party name, and the totals widget.
 */
class JournalsTable
{
    /** "Party > name (…)" or the account path of one side of a stored row (DailyReport, audit). */
    public static function side(Journal $record, string $side): HtmlString
    {
        $isParty = (int) $record->{$side.'_party'} !== 0;
        $id = $record->{$side.'_account'};

        if ($isParty) {
            return new HtmlString('<b>Party > </b>'.e(fetchpartyname($id)).' ('.e((string) fetchbranchname(fetchpartycurrency($id))).')');
        }

        return new HtmlString(LegacyList::accountPath($id, withBranch: true));
    }

    /**
     * The Corporate Tax provision journal (CorporateTaxService::lockedJournal()) and the premium of a
     * Fixing & Premium voucher (PurchaseFixingPremium): no Edit / Delete.
     */
    public static function locked(Journal $record): bool
    {
        return CorporateTaxService::lockedJournal($record->id) !== null
            || (int) ($record->purchase_fixing_id ?? 0) > 0;
    }

    /** SQL: the rows of the listed entry (tbl_journal = its first row), as alias $alias. */
    public static function entryRowsSql(string $alias): string
    {
        return "({$alias}.entry_no = tbl_journal.id OR {$alias}.id = tbl_journal.id)";
    }

    /** One row per entry + entry_total / entry_base_total / entry_lines. */
    public static function entryQuery(Builder $query): Builder
    {
        $rows = fn (string $select) => '(SELECT '.$select.' FROM tbl_journal je WHERE '.self::entryRowsSql('je').')';

        return $query
            ->whereRaw(JournalEntryService::ENTRY_KEY_SQL.' = tbl_journal.id')
            ->select('tbl_journal.*')
            ->selectRaw($rows('SUM(je.amount)').' AS entry_total')
            ->selectRaw($rows('SUM(je.amount * COALESCE(NULLIF(je.exchangerate, 0), 1))').' AS entry_base_total')
            ->selectRaw($rows("COUNT(DISTINCT CONCAT(je.to_party, '-', je.to_account)) + COUNT(DISTINCT CONCAT(je.from_party, '-', je.from_account))").' AS entry_lines');
    }

    /** The entry has a row debiting or crediting this account / party ("12" / "P-5"). */
    public static function whereTouches(Builder|QueryBuilder $query, string $value): void
    {
        $side = app(JournalEntryService::class)->side($value);
        if ($side['id'] === 0) {
            return;
        }
        $flag = $side['is_party'] ? 1 : 0;

        $query->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('tbl_journal as jf')
            ->whereRaw(self::entryRowsSql('jf'))
            ->where(fn (QueryBuilder $w) => $w
                ->where(fn (QueryBuilder $s) => $s->where('jf.from_account', $side['id'])->where('jf.from_party', $flag))
                ->orWhere(fn (QueryBuilder $s) => $s->where('jf.to_account', $side['id'])->where('jf.to_party', $flag))));
    }

    /** Search: an account or party name on any row of the entry. */
    protected static function orWhereNameMatches(Builder $query, string $search): void
    {
        $like = '%'.$search.'%';
        $name = fn (string $side) => fn (QueryBuilder $q) => $q
            ->whereExists(fn (QueryBuilder $a) => $a->selectRaw('1')->from('tbl_account as sa')
                ->whereColumn('sa.id', "js.{$side}_account")->where("js.{$side}_party", 0)->where('sa.name', 'like', $like))
            ->orWhereExists(fn (QueryBuilder $p) => $p->selectRaw('1')->from('tbl_party as sp')
                ->whereColumn('sp.id', "js.{$side}_account")->where("js.{$side}_party", 1)->where('sp.party_name', 'like', $like));

        $query->orWhereExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('tbl_journal as js')
            ->whereRaw(self::entryRowsSql('js'))
            ->where(fn (QueryBuilder $w) => $w->where($name('from'))->orWhere($name('to'))));
    }

    public static function configure(Table $table): Table
    {
        $accuracy = (int) cfg('amount_accuracy');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => self::entryQuery(branch_scope($query, 'tbl_journal.branch', Legacy::sessionBranch())))
            ->defaultSort('date', 'desc')
            ->striped()
            ->searchPlaceholder('Memo, Journal #, account or party')
            ->emptyStateHeading('No journal entries')
            ->emptyStateDescription('Try another date range or clear the filters.')
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Journal #')->sortable()->weight('bold')
                    ->formatStateUsing(fn ($state) => '#'.$state)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('tbl_journal.id', (int) ltrim(trim($search), '#'))),
                TextColumn::make('memo')->label('Memo')->wrap()->placeholder('No memo')
                    ->searchable(query: function (Builder $query, string $search) {
                        $query->where('tbl_journal.memo', 'like', '%'.$search.'%');
                        self::orWhereNameMatches($query, $search);
                    })
                    ->description(function (Journal $record) {
                        $lines = (int) $record->entry_lines;
                        $text = $lines.' account '.($lines === 1 ? 'posting' : 'postings');
                        // the Corporate Tax provision of a year: changed only from the Corporate Tax page
                        if (($year = CorporateTaxService::lockedJournal($record->id)) !== null) {
                            $text .= ' · '.CorporateTaxService::lockBadge($year);
                        }
                        // the premium of a Fixing & Premium voucher: changed only with the voucher
                        if ((int) ($record->purchase_fixing_id ?? 0) > 0) {
                            $text .= ' · '.PurchaseFixingPremium::lockBadge((int) $record->purchase_fixing_id);
                        }

                        return $text;
                    }),
                LegacyList::branchColumn()->toggleable()->visibleFrom('md'),
                TextColumn::make('entry_total')->label('Amount')->alignEnd()->html()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('entry_total', $direction))
                    ->formatStateUsing(fn ($state, Journal $record) => LegacyList::amount($state, $accuracy, fetchcurrencyabb($record->currency)))
                    ->description(fn (Journal $record) => (int) $record->currency !== 1
                        ? number_format((float) $record->entry_base_total, $accuracy).' '.fetchcurrencyabb(1)
                        : null),
                TextColumn::make('creator')->label('Creator')->html()
                    ->state(fn (Journal $record) => new HtmlString(
                        '<b>'.e((string) fetchusername($record->creator)).'</b><br>'.LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')
                    ))
                    ->toggleable()
                    ->visibleFrom('lg'),
                TextColumn::make('editor')->label('Editor')->html()
                    ->state(fn (Journal $record) => (int) ($record->editor ?? 0) !== 0
                        ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                        : '-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                self::dateRangeFilter(),
                LegacyList::branchFilter(),
                Filter::make('account')->label('Account / party')
                    ->schema([
                        Select::make('value')->label('Account / party')
                            ->placeholder('All accounts and parties')
                            ->searchable()
                            ->options(fn () => JournalResource::sideAccountOptions(null, null))
                            ->getSearchResultsUsing(fn (string $search) => JournalResource::sideSearch($search, null, null))
                            ->getOptionLabelUsing(fn ($value) => JournalResource::sideLabel($value)),
                    ])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? self::whereTouches($query, (string) $data['value']) : null)
                    ->indicateUsing(fn (array $data) => filled($data['value'] ?? null)
                        ? 'Account / party: '.strip_tags((string) JournalResource::sideLabel($data['value']))
                        : null),
                SelectFilter::make('currency')->label('Entry currency')
                    ->options(fn () => ExpenseResource::currencyOptions())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('tbl_journal.currency', (int) $data['value']) : null),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Journal $record) => JournalAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                // the printable journal voucher (journal.print; somebody else's entry only with "documents of all users")
                LegacyList::printLink(fn (Journal $record) => route('admin.print.journal', ['id' => $record->id]))
                    ->tooltip('Print voucher')
                    ->visible(fn (Journal $record) => Legacy::seesAllUsers() || (int) $record->creator === Legacy::userId()),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->hidden(fn (Journal $record) => self::locked($record)),
                LegacyList::deleteAction(LegacyDeleter::JOURNAL, 'journal')
                    ->modalDescription('This removes every debit and credit line of the entry from the ledgers and reports. The change is kept in the audit log.')
                    ->hidden(fn (Journal $record) => self::locked($record)),
            ]);
    }

    /** From / until, this month by default (QuickBooks register style); clearing it shows every date. */
    protected static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')->label('Date')
            ->schema([
                DatePicker::make('from')->label('From')->native(false)->displayFormat('d/m/Y')
                    ->default(fn () => now()->startOfMonth()->toDateString()),
                DatePicker::make('until')->label('Until')->native(false)->displayFormat('d/m/Y')
                    ->default(fn () => now()->endOfMonth()->toDateString()),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('tbl_journal.date', '>=', $d))
                ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('tbl_journal.date', '<=', $d)))
            ->indicateUsing(function (array $data): array {
                $out = [];
                if ($data['from'] ?? null) {
                    $out[] = 'From '.LegacyList::fmtDate($data['from'], 'd/m/Y');
                }
                if ($data['until'] ?? null) {
                    $out[] = 'Until '.LegacyList::fmtDate($data['until'], 'd/m/Y');
                }

                return $out;
            });
    }
}
