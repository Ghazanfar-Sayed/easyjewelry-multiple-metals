<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Filament\Pages\Reports\PartyStatement;
use App\Services\GoldLedger\Reports\ObligationService;
use App\Support\GoldLedger\ItemMetal;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "Gold Ledger > Gold Obligations" — port-era page (no legacy file, README "Gold ledger"): the Unfix
 * metal owed in pure grams, apart from priced inventory (App\Services\GoldLedger\Reports\ObligationService):
 *
 *   + a party owes the company metal (an Unfix sale not yet fixed or paid in metal)
 *   − the company owes a party metal (an Unfix purchase not yet fixed or paid)
 *
 * Every movement is matched FIFO against the movements of the other sign that settled it (a fixing,
 * a metal voucher, a return), so the page shows not only the balance but which documents are still
 * open and since when; a party's row opens its movements.
 */
class GoldObligations extends GoldLedgerPage
{
    protected static ?string $navigationLabel = 'Gold Obligations';

    protected static ?string $title = 'Gold Obligations';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reports/gold-obligations';

    public function getSubheading(): ?string
    {
        return 'Unfix metal owed in pure grams, per party, until a fixing prices it or metal settles it. Not inventory and not a profit.';
    }

    protected function usesPeriod(): bool
    {
        return false;
    }

    protected function filterComponents(): array
    {
        return [
            self::toDatePicker('Up to')->placeholder('Today'),
            self::branchSelect(),
            self::metalSelect(),
        ];
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        return $this->cached(function (): array {
            $filters = $this->ledgerFilters();
            $summary = app(ObligationService::class)->summary($filters);
            $statement = PartyStatement::canAccess();

            $rows = [];
            foreach ($summary['rows'] as $row) {
                $rows[(int) $row['party']] = [
                    'party' => (int) $row['party'],
                    'name' => $row['name'],
                    'statement_url' => $statement && $row['party'] > 0 ? PartyStatement::getUrl(['party' => $row['party']]) : null,
                    'balance' => self::grams($row['balance']->abs()),
                    'receivable' => $row['balance']->isPositive(),
                    'direction' => $row['direction'],
                    'movements' => number_format($row['movements']),
                    'open_documents' => number_format($row['open_documents']),
                    'open_since' => self::dmy($row['open_since']),
                    'last_date' => self::dmy($row['last_date']),
                ];
            }

            return [
                'metal' => strtolower(ItemMetal::label($filters->metal)),
                'to' => self::dmy($filters->to),
                'branch' => self::branchLabel($filters->branch),
                'receivable' => self::grams($summary['receivable']),
                'payable' => self::grams($summary['payable']),
                'parties' => count($rows),
                'rows' => $rows,
            ];
        });
    }

    protected function blocksView(): string
    {
        return 'gold-obligations';
    }

    protected function blocks(): array
    {
        return $this->report();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->emptyStateHeading('No metal is owed')
            ->columns([
                TextColumn::make('name')
                    ->label('Party')
                    ->weight('bold')
                    ->url(fn (array $record): ?string => $record['statement_url'], shouldOpenInNewTab: true)
                    ->color(fn (array $record): ?string => $record['statement_url'] ? 'primary' : null),
                self::cell('balance', 'Balance (pure g)')->alignEnd()->weight('bold'),
                TextColumn::make('direction')
                    ->label('Direction')
                    ->badge()
                    ->color(fn (array $record): string => $record['receivable'] ? 'success' : 'warning'),
                TextColumn::make('open_documents')->label('Open documents')->alignEnd(),
                TextColumn::make('open_since')->label('Open since'),
                TextColumn::make('last_date')->label('Last movement'),
                TextColumn::make('movements')->label('Movements')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('movements')
                    ->label('Movements')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->color('gray')
                    ->modalHeading(fn (array $record): string => 'Metal movements — '.$record['name'])
                    ->modalWidth('5xl')
                    ->modalContent(fn (array $record) => view(
                        'filament.pages.reports.gold-ledger.partials.obligation-movements',
                        $this->movementsData($record),
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ]);
    }

    /** The modal of one party: every movement, what settled it and what is still open. */
    protected function movementsData(array $record): array
    {
        $metal = $this->ledgerFilters()->metal;

        return [
            'record' => $record,
            'movements' => array_map(fn (array $m) => [
                'date' => self::dmy($m['date']),
                'kind' => $m['kind'],
                'reference' => $m['reference'],
                'url' => $this->documentUrl($m['source_type'], $m['source_id']),
                'qty' => self::grams($m['qty']),
                'positive' => $m['qty']->isPositive(),
                'settled' => self::grams($m['settled']),
                'open' => self::grams($m['open']),
                'is_open' => $m['open']->isPositive(),
            ], app(ObligationService::class)->movements((int) $record['party'], $metal, $this->ledgerFilters()->to)),
        ];
    }
}
