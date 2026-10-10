<?php

namespace App\Services;

use App\Support\Fifo\FifoEngine;
use App\Support\Fifo\MarketRate;
use App\Support\Fifo\Movement;
use App\Support\Fifo\NonBarcodeMovements;
use App\Support\Fifo\ReferencePrice;
use Illuminate\Support\Facades\DB;

/**
 * FIFO gross profit of the non-barcoded items for the Profit & Loss report (Filament
 * ProfitAndLossSheet and Classic ProfitandlosssheetController).
 *
 * Nothing is stored: every call replays all non-barcode movements from the beginning
 * (App\Support\Fifo\FifoEngine), so edits, deletes and backdated documents are always
 * reflected. Sales and COGS follow the branch filter (the document line's branch); the stock
 * reconciliation is company-wide, because an item is one cost pool for all branches.
 */
class FifoProfitService
{
    private const OTHER_INFLOWS = [Movement::OPENING, Movement::EXCHANGE_IN, Movement::RECEIPT];

    /** @var list<array<string, mixed>>|null */
    private ?array $results = null;

    /** @return list<array<string, mixed>> FifoEngine rows of every non-barcode movement */
    public function results(): array
    {
        if ($this->results === null) {
            $movements = NonBarcodeMovements::all();
            $prices = new ReferencePrice($movements, new MarketRate);
            $this->results = FifoEngine::run($movements, fn (Movement $m) => $prices->perGram($m), fn (Movement $m) => $prices->ceiling($m));
        }

        return $this->results;
    }

    /**
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     */
    public function summary(?string $fromdate, ?string $todate, int|string|null $branch): array
    {
        $from = todbdate($fromdate, '1970-01-01');
        $to = todbdate($todate, date('Y-m-d'));
        $branchId = ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) ? null : (int) $branch;

        $totals = ['sales' => 0.0, 'returns' => 0.0, 'cogs' => 0.0, 'sold' => 0.0, 'returned' => 0.0, 'provisional' => 0.0];
        $items = [];

        $stock = [
            'start' => [0.0, 0.0],
            'purchases' => [0.0, 0.0],
            'other_in' => [0.0, 0.0],
            'returns_in' => [0.0, 0.0],
            'cogs' => [0.0, 0.0],
            'settlements' => [0.0, 0.0],
        ];

        foreach ($this->results() as $row) {
            /** @var Movement $m */
            $m = $row['movement'];
            $grams = max(0.0, $m->pweight);
            $amount = $m->isIn() ? $row['value'] : $row['cost'];

            // ---- company-wide stock reconciliation ----
            if ($m->date < $from) {
                $stock['start'][0] += $m->isIn() ? $grams : -$grams;
                $stock['start'][1] += $m->isIn() ? $amount : -$amount;
            } elseif ($m->date <= $to) {
                $bucket = match (true) {
                    $m->kind === Movement::PURCHASE => 'purchases',
                    in_array($m->kind, self::OTHER_INFLOWS, true) => 'other_in',
                    $m->kind === Movement::SALES_RETURN => 'returns_in',
                    $m->kind === Movement::SALE => 'cogs',
                    default => 'settlements', // exchange out, metal paid, purchase return
                };
                $stock[$bucket][0] += $grams;
                $stock[$bucket][1] += $amount;
            }

            // ---- sales / returns of the period and branch ----
            if ($m->date < $from || $m->date > $to || ! in_array($m->kind, [Movement::SALE, Movement::SALES_RETURN], true)) {
                continue;
            }
            if ($branchId !== null && $m->branch !== $branchId) {
                continue;
            }

            $item = $items[$m->itemId] ??= ['item_id' => $m->itemId, 'sold' => 0.0, 'sales' => 0.0, 'cogs' => 0.0, 'provisional' => 0.0];

            if ($m->kind === Movement::SALE) {
                $totals['sales'] += $row['revenue'];
                $totals['cogs'] += $row['cost'];
                $totals['sold'] += $grams;
                $totals['provisional'] += $row['provisional'];

                $item['sold'] += $grams;
                $item['sales'] += $row['revenue'];
                $item['cogs'] += $row['cost'];
                $item['provisional'] += $row['provisional'];
            } else {
                $totals['returns'] += $row['revenue'];
                $totals['cogs'] -= $row['value'];
                $totals['returned'] += $grams;

                $item['sold'] -= $grams;
                $item['sales'] -= $row['revenue'];
                $item['cogs'] -= $row['value'];
            }

            $items[$m->itemId] = $item;
        }

        $netSales = $totals['sales'] - $totals['returns'];
        $grossProfit = $netSales - $totals['cogs'];

        $end = [
            $stock['start'][0] + $stock['purchases'][0] + $stock['other_in'][0] + $stock['returns_in'][0] - $stock['cogs'][0] - $stock['settlements'][0],
            $stock['start'][1] + $stock['purchases'][1] + $stock['other_in'][1] + $stock['returns_in'][1] - $stock['cogs'][1] - $stock['settlements'][1],
        ];

        return [
            'from' => $from,
            'to' => $to,
            'branch' => $branchId === null ? 'All branches' : (string) fetchbranchname($branchId),
            'sales' => $totals['sales'],
            'returns' => $totals['returns'],
            'net_sales' => $netSales,
            'cogs' => $totals['cogs'],
            'gross_profit' => $grossProfit,
            'margin' => self::margin($grossProfit, $netSales),
            'sold' => $totals['sold'] - $totals['returned'],
            'provisional' => $totals['provisional'],
            'items' => $this->itemRows($items),
            'stock' => [
                ['label' => 'Stock at start ('.date('d/m/Y', strtotime($from)).')', 'sign' => '', 'pweight' => $stock['start'][0], 'value' => $stock['start'][1]],
                ['label' => 'Purchases', 'sign' => '+', 'pweight' => $stock['purchases'][0], 'value' => $stock['purchases'][1]],
                ['label' => 'Openings, exchanges in, metal received', 'sign' => '+', 'pweight' => $stock['other_in'][0], 'value' => $stock['other_in'][1]],
                ['label' => 'Sales returns', 'sign' => '+', 'pweight' => $stock['returns_in'][0], 'value' => $stock['returns_in'][1]],
                ['label' => 'Cost of goods sold', 'sign' => '−', 'pweight' => $stock['cogs'][0], 'value' => $stock['cogs'][1]],
                ['label' => 'Exchanges out, metal paid, purchase returns', 'sign' => '−', 'pweight' => $stock['settlements'][0], 'value' => $stock['settlements'][1]],
                ['label' => 'Stock at end ('.date('d/m/Y', strtotime($to)).')', 'sign' => '=', 'pweight' => $end[0], 'value' => $end[1]],
            ],
        ];
    }

    /** Per-item rows (only items sold or returned in the period), by gross profit. */
    private function itemRows(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $names = DB::table('tbl_item')->whereIn('id', array_keys($items))->get(['id', 'item_code', 'description'])->keyBy('id');

        $rows = [];
        foreach ($items as $item) {
            $grossProfit = $item['sales'] - $item['cogs'];
            $rows[] = [
                'item_code' => trim((string) ($names[$item['item_id']]->item_code ?? '')),
                'description' => trim((string) ($names[$item['item_id']]->description ?? '')),
                'sold' => $item['sold'],
                'sales' => $item['sales'],
                'cogs' => $item['cogs'],
                'gross_profit' => $grossProfit,
                'margin' => self::margin($grossProfit, $item['sales']),
                'provisional' => $item['provisional'],
            ];
        }

        usort($rows, fn (array $a, array $b) => [$b['gross_profit'], $a['item_code']] <=> [$a['gross_profit'], $b['item_code']]);

        return $rows;
    }

    private static function margin(float $grossProfit, float $sales): ?float
    {
        return abs($sales) > 1e-9 ? $grossProfit / $sales * 100 : null;
    }
}
