<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Services\GoldLedger\Reports\EventReport;
use App\Support\GoldLedger\Dec;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * What the Gold Trading P&L and the Making P&L pages share (both read an
 * App\Services\GoldLedger\Reports\EventReport): the filter set, a statement with one row per event
 * kind, the detail lines of the period (paginated, newest first) and the drill-down from one line
 * to the cost layers it consumed.
 */
abstract class EventPnlPage extends GoldLedgerPage
{
    abstract protected function service(): EventReport;

    /** @return list<int> the event kinds of the transaction-type filter */
    abstract protected function kinds(): array;

    /** @return list<TextColumn> */
    abstract protected function columns(): array;

    /** Name of the row action / modal ("FIFO layers", "Cost layers"). */
    abstract protected function layersLabel(): string;

    /** @return array{unit: string, grams: string, line: string, note: string} the modal's column labels, the line's grams key and the explanation */
    abstract protected function layersLabels(): array;

    protected function filterComponents(): array
    {
        return [
            ...self::periodComponents(),
            self::branchSelect(),
            self::itemSelect(),
            self::karatSelect(),
            self::barcodeInput(),
            self::kindSelect($this->kinds()),
            self::metalSelect(),
        ];
    }

    /**
     * The statement and the detail lines of the current filter state, formatted for display.
     *
     * @return array{statement: list<array<string, mixed>>, totals: array<string, mixed>, uncovered: ?array<string, string>, period: string, rows: array<int, array<string, mixed>>}
     */
    public function report(): array
    {
        return $this->cached(function (): array {
            $filters = $this->ledgerFilters();
            $summary = $this->service()->summary($filters, true);

            $rows = [];
            foreach ($summary['lines'] as $line) {
                $rows[(int) $line['id']] = $this->lineRow($line);
            }

            $totals = $summary['totals'];

            return [
                'statement' => array_map(fn (array $row) => $this->statementRow($row), $summary['statement']),
                'totals' => $this->statementRow(['label' => 'Total'] + $totals),
                'uncovered' => $totals['uncovered']->isZero() ? null : [
                    'qty' => self::grams($totals['uncovered']),
                    'revenue' => self::cash($totals['uncovered_revenue']),
                ],
                'period' => $filters->period(),
                'rows' => $rows,
            ];
        });
    }

    /** One statement row (or the total) as display strings. */
    protected function statementRow(array $row): array
    {
        return [
            'label' => (string) $row['label'],
            'count' => number_format((int) $row['count']),
            'qty' => self::grams($row['qty']),
            'gross' => self::grams($row['gross']),
            'revenue' => self::cash($row['revenue']),
            'cost' => self::cash($row['cost']),
            'carried' => self::cash($row['carried']),
            'realized' => self::cash($row['realized']),
            'tone' => self::tone($row['realized']),
        ];
    }

    /** One EventReport::lines() row as a table record. */
    protected function lineRow(array $line): array
    {
        return [
            'id' => (int) $line['id'],
            'date' => self::dmy($line['date']),
            'kind_label' => (string) $line['kind_label'],
            'reference' => (string) $line['reference'],
            'source_type' => (string) $line['source_type'],
            'source_id' => (int) $line['source_id'],
            'party' => (string) $line['party'],
            'item_code' => (string) $line['item_code'],
            'karat' => (string) $line['karat'],
            'barcode' => (string) $line['barcode'],
            'gross' => self::grams($line['gross']),
            'purity' => self::purity($line['purity']),
            'qty' => self::grams($line['qty']),
            'unit_price' => self::perGram($line['unit_price']),
            'per_gross' => self::perGram($line['per_gross']),
            'revenue' => self::cash($line['revenue']),
            'cost' => self::cash($line['cost']),
            'carried' => self::cash($line['carried']),
            'realized' => self::cash($line['realized']),
            'realized_negative' => self::negative($line['realized']),
            'flags' => self::flagLabels($line['flags']),
            'flag_keys' => $line['flags'],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            // the statement above always sums the FULL period — see Support\PaginatesRowArrays
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->emptyStateHeading('Nothing was realised in this period')
            ->emptyStateDescription('Change the period or the filters above.')
            ->columns($this->columns())
            ->recordActions([$this->layersAction()]);
    }

    /** The document column: links to the document's panel page, the event kind underneath. */
    protected function referenceColumn(): TextColumn
    {
        return TextColumn::make('reference')
            ->label('Reference')
            ->weight('bold')
            ->description(fn (array $record): string => $record['kind_label'])
            ->url(fn (array $record): ?string => $this->documentUrl($record['source_type'], $record['source_id']), shouldOpenInNewTab: true)
            ->color(fn (array $record): ?string => $this->documentUrl($record['source_type'], $record['source_id']) ? 'primary' : null);
    }

    protected function flagsColumn(): TextColumn
    {
        return TextColumn::make('flags')
            ->label('Flags')
            ->badge()
            ->color(fn (string $state): string => $state === self::FLAG_LABELS['deemed'] ? 'warning' : 'danger')
            ->tooltip(fn (array $record): string => implode(' · ', array_map(
                fn (string $flag) => self::FLAG_HINTS[$flag] ?? $flag,
                $record['flag_keys'],
            )))
            ->placeholder('');
    }

    protected function layersAction(): Action
    {
        return Action::make('layers')
            ->label($this->layersLabel())
            ->icon(Heroicon::OutlinedQueueList)
            ->color('gray')
            ->modalHeading(fn (array $record): string => $this->layersLabel().' — '.$record['reference'])
            ->modalWidth('6xl')
            ->modalContent(fn (array $record) => view(
                'filament.pages.reports.gold-ledger.partials.cost-layers',
                $this->layersData($record),
            ))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    /** The modal of one line: the layers its cost came from (EventReport::allocations()). */
    protected function layersData(array $record): array
    {
        $qty = Dec::zero(Dec::WEIGHT);
        $cost = Dec::zero();
        $layers = [];

        foreach ($this->service()->allocations((int) $record['id']) as $allocation) {
            $qty = $qty->plus($allocation['qty']);
            $cost = $cost->plus($allocation['cost']);

            $layers[] = [
                'reference' => $allocation['reference'],
                'url' => $this->documentUrl($allocation['source_type'], $allocation['source_id']),
                'date' => self::dmy($allocation['layer_date']),
                'unit_cost' => self::perGram($allocation['unit_cost']),
                'qty' => self::grams($allocation['qty']),
                'cost' => self::cash($allocation['cost']),
                'basis' => $allocation['basis'],
                'repointed' => $allocation['repointed'],
                'barcode' => $allocation['barcode'],
            ];
        }

        return [
            'record' => $record,
            'layers' => $layers,
            'totals' => ['qty' => self::grams($qty), 'cost' => self::cash($cost)],
            'labels' => $this->layersLabels(),
            'deemed' => in_array('deemed', $record['flag_keys'], true),
            'uncovered' => in_array('uncovered', $record['flag_keys'], true),
        ];
    }
}
