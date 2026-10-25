<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Services\GoldLedger\Reports\GoldBusinessSummaryService;
use App\Support\GoldLedger\ItemMetal;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/**
 * "Gold Ledger > Gold Business Summary" — port-era page (no legacy file, README "Gold ledger"):
 * the results of the period side by side, each in its own block and deliberately NEVER added into
 * one profit figure — the business keeps gold trading and making as two unrelated results
 * (App\Services\GoldLedger\Reports\GoldBusinessSummaryService):
 *
 *   Gold trading        realised on priced gold (Gold Trading P&L)
 *   Making              realised on making charges (Making P&L)
 *   Operating expenses  the Expense accounts of the period — the definition of the Profit & Loss
 *                       Statement (TradingProfitService::accountMovement, tbl_account type 2)
 *   Unrealized          the metal still on hand at today's rate against its FIFO cost (Gold
 *                       Inventory Valuation) — never realised, shown for information
 *
 * There is no combined total anywhere on this page, by design.
 */
class GoldBusinessSummary extends GoldLedgerPage
{
    protected static ?string $navigationLabel = 'Gold Business Summary';

    protected static ?string $title = 'Gold Business Summary';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reports/gold-business-summary';

    public function getSubheading(): ?string
    {
        return 'The results of the period side by side: gold trading, making, operating expenses and the unrealized position — each on its own.';
    }

    protected function filterComponents(): array
    {
        return [
            ...self::periodComponents(),
            self::branchSelect(),
            self::metalSelect(),
            TextInput::make('rate')
                ->label('Pure rate override')
                ->numeric()
                ->minValue(0)
                ->live(onBlur: true)
                ->suffix(fn (): string => self::currency().'/g')
                ->placeholder('Current pure rate')
                ->helperText('For the unrealized block only.'),
        ];
    }

    /** No list on this page: filters and the four blocks. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            View::make('filament.pages.reports.gold-ledger.gold-business-summary')
                ->viewData(fn (): array => $this->blocks()),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->records(fn (): array => [])->paginated(false);
    }

    public function rateOverride(): ?string
    {
        $rate = $this->filter('rate');

        return is_numeric($rate) && (float) $rate > 0 ? (string) $rate : null;
    }

    protected function blocksView(): string
    {
        return 'gold-business-summary';
    }

    /** @return array<string, mixed> the four blocks, formatted for display */
    protected function blocks(): array
    {
        return $this->cached(function (): array {
            $filters = $this->ledgerFilters();
            $summary = app(GoldBusinessSummaryService::class)->summary($filters, $this->rateOverride());

            $gold = $summary['gold']['totals'];
            $making = $summary['making']['totals'];
            $valuation = $summary['valuation'];
            $snapshot = $valuation['snapshot'];
            $hasRate = ! $valuation['rate']->isZero();

            $links = $this->linkFilters();
            $valuationLinks = array_filter(['metal' => $links['metal'] ?? null, 'rate' => $this->rateOverride()]);

            return [
                'period' => $filters->period(),
                'branch' => self::branchLabel($filters->branch),
                'metal' => strtolower(ItemMetal::label($filters->metal)),
                'gold' => [
                    'revenue' => self::cash($gold['revenue']),
                    'cost' => self::cash($gold['cost']),
                    'realized' => self::cash($gold['realized']),
                    'tone' => self::tone($gold['realized']),
                    'qty' => self::grams($gold['qty']),
                    'uncovered' => $gold['uncovered']->isZero() ? null : self::grams($gold['uncovered']),
                    'url' => GoldTradingPnl::getUrl(['filters' => $links]),
                ],
                'making' => [
                    'revenue' => self::cash($making['revenue']),
                    'cost' => self::cash($making['cost']),
                    'carried' => $making['carried']->isZero() ? null : self::cash($making['carried']),
                    'realized' => self::cash($making['realized']),
                    'tone' => self::tone($making['realized']),
                    'gross' => self::grams($making['gross']),
                    'url' => GoldMakingPnl::getUrl(['filters' => $links]),
                ],
                'expenses' => [
                    'amount' => self::cash($summary['expenses']),
                    'url' => TradingProfitAndLoss::canAccess()
                        ? TradingProfitAndLoss::getUrl(['filters' => array_intersect_key($links, array_flip(['period', 'fromdate', 'todate', 'branch']))])
                        : null,
                ],
                'valuation' => [
                    'has_rate' => $hasRate,
                    'rate' => $hasRate ? self::perGram($valuation['rate']) : '—',
                    'qty' => self::grams($valuation['qty']),
                    'cost' => self::cash($valuation['cost']),
                    'market' => $hasRate ? self::cash($valuation['market']) : '—',
                    'unrealized' => $hasRate ? self::cash($valuation['unrealized']) : '—',
                    'tone' => $hasRate ? self::tone($valuation['unrealized']) : '',
                    'making' => self::cash($valuation['making']),
                    'url' => GoldInventoryValuation::getUrl(['filters' => $valuationLinks]),
                    'snapshot' => $snapshot === null ? null : [
                        'id' => (int) $snapshot->id,
                        'as_of' => self::dmy($snapshot->as_of),
                        'rate' => self::perGram($snapshot->gold_rate),
                        'market' => self::cash($snapshot->market_value),
                        'cost' => self::cash($snapshot->fifo_cost),
                        'unrealized' => self::cash($snapshot->unrealized),
                        'tone' => self::tone($snapshot->unrealized),
                        'note' => (string) $snapshot->note,
                    ],
                ],
                'obligations_url' => GoldObligations::getUrl(['filters' => array_intersect_key($links, array_flip(['branch', 'metal'])) + ['todate' => $filters->to]]),
            ];
        });
    }
}
