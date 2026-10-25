<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Services\GoldLedger\Reports\InventoryValuationService;
use App\Support\GoldLedger\Dec;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * "Gold Ledger > Gold Inventory Valuation" — port-era page (no legacy file, README "Gold ledger"):
 * the UNREALIZED side, kept apart from every realised figure
 * (App\Services\GoldLedger\Reports\InventoryValuationService):
 *
 *   market value      = priced pure grams still on hand × the current pure rate
 *   historical cost   = what those grams cost (the FIFO layers they sit in, at their own rates)
 *   unrealized        = market value − historical cost
 *
 * Nothing here is posted: the layers keep their original costs, so the gain is never booked and
 * never counted again when the gold is later sold. "Save snapshot" stores the figures of the
 * moment (tbl_ledger_valuation_snapshot) and touches no layer. The making still in stock is valued
 * separately, at its recorded cost; Unfix obligations are a memo, not inventory.
 *
 * The current rate is the pure-gram value of the navbar's 22K rate unless a rate is typed. The
 * branch filter narrows the physical stock only: priced gold is one company-wide pool per metal.
 */
class GoldInventoryValuation extends GoldLedgerPage
{
    protected static ?string $navigationLabel = 'Gold Inventory Valuation';

    protected static ?string $title = 'Gold Inventory Valuation';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/gold-inventory-valuation';

    public function getSubheading(): ?string
    {
        return 'The priced gold still on hand at the current pure rate against its FIFO cost: an UNREALIZED gain or loss, never part of the realised P&L. '
            .'Making in stock is valued at its recorded cost; Unfix metal owed is a memo.';
    }

    protected function usesPeriod(): bool
    {
        return false;
    }

    protected function filterComponents(): array
    {
        return [
            self::metalSelect(),
            self::itemSelect(),
            self::karatSelect(),
            self::branchSelect()->helperText('Physical stock only: priced gold is one company-wide pool.'),
            self::barcodeInput()->helperText('Physical stock and making only.'),
            TextInput::make('rate')
                ->label('Pure rate override')
                ->numeric()
                ->minValue(0)
                ->live(onBlur: true)
                ->suffix(fn (): string => self::currency().'/g')
                ->placeholder(fn (): string => $this->currentRateText())
                ->helperText(fn (): string => 'Empty = the current pure rate ('.$this->currentRateText().').'),
        ];
    }

    /** The typed rate, or null for the current one. */
    public function rateOverride(): ?string
    {
        $rate = $this->filter('rate');

        return is_numeric($rate) && (float) $rate > 0 ? (string) $rate : null;
    }

    protected function currentRateText(): string
    {
        $rate = app(InventoryValuationService::class)->rate($this->ledgerFilters());

        return $rate->isZero() ? 'none for this metal' : number_format(Dec::float($rate), self::amountAccuracy());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('snapshot')
                ->label('Save snapshot')
                ->icon(Heroicon::OutlinedCamera)
                ->color('primary')
                ->modalHeading('Save a valuation snapshot')
                ->modalDescription(fn (): string => 'Stores today\'s '.strtolower($this->report()['metal']).' valuation at '
                    .strip_tags($this->report()['priced']['rate']).' per pure gram: the whole '.strtolower($this->report()['metal'])
                    .' stock, whatever the item / karat filters. It changes no cost layer and no realised figure.')
                ->schema([
                    Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(500),
                ])
                ->modalSubmitActionLabel('Save snapshot')
                ->disabled(fn (): bool => ! $this->report()['has_rate'])
                ->tooltip(fn (): ?string => $this->report()['has_rate'] ? null : 'There is no current rate for this metal: type a pure rate first.')
                ->action(function (array $data): void {
                    $id = app(InventoryValuationService::class)->snapshot(
                        $this->ledgerFilters(),
                        $this->rateOverride(),
                        trim((string) ($data['note'] ?? '')),
                        (int) auth()->id(),
                    );
                    $this->forgetReport();

                    Notification::make()->title('Snapshot #'.$id.' saved')->success()->send();
                }),
            $this->printAction(),
        ];
    }

    /** @return array<string, mixed> the valuation of the current filter state, formatted for display */
    public function report(): array
    {
        return $this->cached(function (): array {
            $summary = app(InventoryValuationService::class)->summary($this->ledgerFilters(), $this->rateOverride());
            $hasRate = ! $summary['rate']->isZero();
            $totals = $summary['totals'];

            $rows = [];
            foreach ($summary['layers'] as $layer) {
                $rows[(int) $layer['id']] = [
                    'reference' => $layer['reference'],
                    'source_type' => $layer['source_type'],
                    'source_id' => $layer['source_id'],
                    'date' => self::dmy($layer['date']),
                    'item_code' => $layer['item_code'],
                    'karat' => $layer['karat'],
                    'basis' => $layer['basis'],
                    'deemed' => $layer['deemed'],
                    'unit_cost' => self::perGram($layer['unit_cost']),
                    'qty' => self::grams($layer['qty']),
                    'cost' => self::cash($layer['cost']),
                    'market' => $hasRate ? self::cash($layer['market']) : '',
                    'unrealized' => $hasRate ? self::cash($layer['unrealized']) : '',
                    'unrealized_negative' => $hasRate && self::negative($layer['unrealized']),
                ];
            }

            $snapshots = $summary['snapshots'];
            $users = DB::table('tbl_user')->whereIn('userid', array_map(fn ($s) => (int) $s->user_id, $snapshots))->pluck('username', 'userid');

            return [
                'metal' => $summary['metal'],
                'has_rate' => $hasRate,
                'branch' => self::branchLabel($summary['filters']->branch),
                'priced' => [
                    'qty' => self::grams($totals['qty']),
                    'cost' => self::cash($totals['cost']),
                    'average' => $totals['average'] === null ? '—' : self::perGram($totals['average']),
                    'rate' => $hasRate ? self::perGram($summary['rate']) : '—',
                    'rate_label' => $summary['rate_is_override'] ? 'Pure rate (typed)' : 'Current pure rate',
                    'market' => $hasRate ? self::cash($totals['market']) : '—',
                    'unrealized' => $hasRate ? self::cash($totals['unrealized']) : '—',
                    'tone' => $hasRate ? self::tone($totals['unrealized']) : '',
                    'layers' => number_format(count($summary['layers'])),
                    'deemed' => count(array_filter($summary['layers'], fn ($layer) => $layer['deemed'])),
                ],
                'physical' => [
                    'pieces' => number_format($summary['physical']['pieces']),
                    'gross' => self::grams($summary['physical']['gross']),
                    'pure' => self::grams($summary['physical']['pure']),
                ],
                'making' => [
                    'gross' => self::grams($summary['making']['gross']),
                    'cost' => self::cash($summary['making']['cost']),
                    'items' => array_map(fn (array $item) => [
                        'item_code' => $item['item_code'] !== '' ? $item['item_code'] : '#'.$item['item_id'],
                        'karat' => $item['karat'],
                        'layers' => number_format($item['layers']),
                        'gross' => self::grams($item['gross']),
                        'cost' => self::cash($item['cost']),
                        'per_gram' => self::perGram($item['per_gram']),
                    ], $summary['making']['items']),
                ],
                'obligations' => [
                    'receivable' => self::grams($summary['obligations']['receivable']),
                    'payable' => self::grams($summary['obligations']['payable']),
                ],
                'snapshots' => array_map(fn ($s) => [
                    'id' => (int) $s->id,
                    'as_of' => self::dmy($s->as_of),
                    'taken_at' => $s->taken_at ? date('d/m/Y H:i', strtotime((string) $s->taken_at)) : '',
                    'user' => (string) ($users[(int) $s->user_id] ?? ''),
                    'rate' => self::perGram($s->gold_rate),
                    'qty' => self::grams($s->priced_qty),
                    'cost' => self::cash($s->fifo_cost),
                    'market' => self::cash($s->market_value),
                    'unrealized' => self::cash($s->unrealized),
                    'tone' => self::tone($s->unrealized),
                    'making' => self::cash($s->making_value),
                    'note' => (string) $s->note,
                ], $snapshots),
                'rows' => $rows,
            ];
        });
    }

    protected function blocksView(): string
    {
        return 'gold-inventory-valuation';
    }

    protected function blocks(): array
    {
        return $this->report();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn (): string => 'Open priced '.strtolower($this->report()['metal']).' layers')
            ->description('Every priced layer with grams left, oldest first: the FIFO order the next sale will take them in.')
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->emptyStateHeading('No priced metal on hand')
            ->columns([
                TextColumn::make('reference')
                    ->label('Reference')
                    ->weight('bold')
                    ->url(fn (array $record): ?string => $this->documentUrl($record['source_type'], $record['source_id']), shouldOpenInNewTab: true)
                    ->color(fn (array $record): ?string => $this->documentUrl($record['source_type'], $record['source_id']) ? 'primary' : null),
                TextColumn::make('date')->label('Date'),
                TextColumn::make('item_code')->label('Item'),
                TextColumn::make('karat')->label('Karat'),
                TextColumn::make('basis')
                    ->label('Cost basis')
                    ->badge()
                    ->color(fn (array $record): string => $record['deemed'] ? 'warning' : 'gray')
                    ->tooltip(fn (array $record): ?string => $record['deemed'] ? 'Deemed: costed at the gold rate on the books for its date (no cost of its own)' : null),
                self::cell('unit_cost', 'Cost / pure g')->alignEnd(),
                self::cell('qty', 'Pure g left')->alignEnd(),
                self::cell('cost', 'FIFO cost')->alignEnd(),
                self::cell('market', 'Market value')->alignEnd(),
                self::signedCell('unrealized', 'Unrealized')->alignEnd()->weight('bold'),
            ]);
    }
}
