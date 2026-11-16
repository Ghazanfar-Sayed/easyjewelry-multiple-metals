<?php

namespace App\Filament\Resources\Journals\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Models\Journal;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "Journals > View Journals" (legacy viewjournals.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest date first;
 *  - Edit opens the Filament EditJournal page (replaces editjournal.php);
 *  - From / To are either an account path "Type > [Sub-account > ] Account (Branch)" or,
 *    when from_party / to_party = 1, "Party > name (fetchbranchname(party currency))"
 *    (the legacy quirk of passing the party's currency id to fetchbranchname is kept);
 *  - creator + created timestamp, editor + edited timestamp ("-" when never edited);
 *  - the legacy page referenced an undefined $disabled, so nothing is disabled;
 *  - delete = ajaxdelete type 37;
 *  - the Corporate Tax provision journal has no Edit / Delete and shows "Locked: Corporate Tax FY …".
 */
class JournalsTable
{
    public static function side(Journal $record, string $side): HtmlString
    {
        $isParty = (int) $record->{$side.'_party'} !== 0;
        $id = $record->{$side.'_account'};

        if ($isParty) {
            return new HtmlString('<b>Party > </b>'.e(fetchpartyname($id)).' ('.e((string) fetchbranchname(fetchpartycurrency($id))).')');
        }

        return new HtmlString(LegacyList::accountPath($id, withBranch: true));
    }

    /** The Corporate Tax provision journal: no Edit / Delete (CorporateTaxService::lockedJournal()). */
    public static function locked(Journal $record): bool
    {
        return CorporateTaxService::lockedJournal($record->id) !== null;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Journal ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('from_account')->label('From')->html()
                    ->state(fn (Journal $record) => self::side($record, 'from')),
                TextColumn::make('to_account')->label('To')->html()
                    ->state(fn (Journal $record) => self::side($record, 'to')),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap()
                    // the Corporate Tax provision of a year: changed only from the Corporate Tax page
                    ->description(fn (Journal $record) => ($year = CorporateTaxService::lockedJournal($record->id)) !== null
                        ? new HtmlString('<span style="display:inline-block;padding:1px 6px;border-radius:6px;font-size:.75rem;font-weight:600;background:rgba(107,114,128,.15)" title="'.e(CorporateTaxService::lockMessage($year)).'">&#128274; '.e(CorporateTaxService::lockBadge($year)).'</span>')
                        : null),
                LegacyList::moneyColumn('amount', 'Amount'),
                TextColumn::make('creator')->label('Creator')->html()
                    ->state(fn (Journal $record) => new HtmlString(
                        '<b>'.e((string) fetchusername($record->creator)).'</b><br>'.LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')
                    )),
                TextColumn::make('editor')->label('Editor')->html()
                    ->state(fn (Journal $record) => (int) ($record->editor ?? 0) !== 0
                        ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                        : '-'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Journal $record) => \App\Filament\Resources\JournalAudits\JournalAuditResource::urlForDocument((int) $record->id), 'info', \Filament\Support\Icons\Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->hidden(fn (Journal $record) => self::locked($record)),
                LegacyList::deleteAction(LegacyDeleter::JOURNAL, 'journal')
                    ->hidden(fn (Journal $record) => self::locked($record)),
            ]);
    }
}
