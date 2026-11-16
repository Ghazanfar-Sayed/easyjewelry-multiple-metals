<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Tables\JournalsTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Models\Journal;
use App\Services\CorporateTaxService;
use App\Support\LegacyAccess;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Journal" (legacy viewjournal.php, ViewjournalController).
 *
 * Figures of the legacy card: journal number, date, memo, currency, From / To and amount. From / To
 * are the same labels the list builds (JournalsTable::side): an account path
 * "Type > [Sub-account > ] Account (Branch)" or, when from_party / to_party = 1,
 * "Party > name (fetchbranchname(party currency))" - the legacy quirk is kept.
 * The legacy page had no branch check, no print page and no attachments.
 */
class ViewJournal extends ViewRecord
{
    protected static string $resource = JournalResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewjournal', 'viewjournals']);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);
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
            // the Corporate Tax provision journal is changed only from the Corporate Tax page
            EditAction::make()->color('warning')
                ->hidden(fn () => JournalsTable::locked($this->getRecord())),
            \Filament\Actions\Action::make('corporateTax')
                ->label(fn () => CorporateTaxService::lockBadge((int) CorporateTaxService::lockedJournal($this->getRecord()->getKey())))
                ->icon(\Filament\Support\Icons\Heroicon::OutlinedLockClosed)
                ->color('gray')
                ->tooltip(fn () => CorporateTaxService::lockMessage((int) CorporateTaxService::lockedJournal($this->getRecord()->getKey())))
                ->url(fn () => \App\Filament\Pages\Reports\CorporateTax::getUrl(['year' => CorporateTaxService::lockedJournal($this->getRecord()->getKey())]))
                ->visible(fn () => JournalsTable::locked($this->getRecord())),
            \Filament\Actions\Action::make('log')
                ->label('Audit Log')
                ->icon(\Filament\Support\Icons\Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => \App\Filament\Resources\JournalAudits\JournalAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => \App\Support\Legacy::role() === 1),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Journal')
                    ->columns(2)
                    ->components([
                        TextEntry::make('id')->label('Journal #')->weight('bold'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (Journal $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),

                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (Journal $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('amount')->label('Amount')->weight('bold')
                            ->state(fn (Journal $record) => DocumentViewActions::money($record->amount, $record->currency)),

                        TextEntry::make('from_account')->label('From')->html()
                            ->state(fn (Journal $record) => JournalsTable::side($record, 'from')),

                        TextEntry::make('to_account')->label('To')->html()
                            ->state(fn (Journal $record) => JournalsTable::side($record, 'to')),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->collapsed()
                    ->components([
                        // The legacy card kept the exchange rate in a display:none block.
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (Journal $record) => number_format((float) $record->exchangerate, TransactionMath::exchangeRateAccuracy())),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (Journal $record) => fetchbranchname($record->branch)),
                        TextEntry::make('creator')->label('Creator')->html()
                            ->state(fn (Journal $record) => new HtmlString(
                                '<b>'.e((string) fetchusername($record->creator)).'</b><br>'.LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')
                            )),
                        TextEntry::make('editor')->label('Editor')->html()
                            ->state(fn (Journal $record) => (int) ($record->editor ?? 0) !== 0
                                ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                                : '-'),
                    ]),
            ]);
    }
}
