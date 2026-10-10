<?php

namespace App\Support\Fifo;

/**
 * FIFO costing of non-barcoded items, in pure grams — pure PHP, no database.
 *
 * Every item is one cost pool for the whole company (branch transfers do not change its cost).
 * The movements of an item are replayed in date order (inflows before outflows on the same
 * day) and:
 *
 *  - every inflow becomes a cost layer {grams, unit cost}. Its unit cost is its own value / g;
 *    an inflow without a value of its own (opening, exchange in, metal received, an unpriced
 *    wholesale bill) enters at the average cost of the layers on hand, or at the reference
 *    price of the item on its date when nothing is on hand, plus its making; a sales return
 *    re-enters at the FIFO cost per gram of the item's latest sale before it;
 *  - every outflow consumes the oldest layers first and records which layers it used;
 *  - an outflow larger than the stock on hand leaves a shortfall that the next inflow covers
 *    first ("back-fill"); a shortfall nobody ever covers is costed provisionally at the item's
 *    last inflow cost per gram (else its reference price on the outflow's date) and reported as
 *    'provisional' grams.
 *
 * Every unit cost the engine derives itself (the cases above that are not a priced line) is
 * capped by the optional $ceiling.
 *
 * The average cost of the stock on hand is only reported ('after') and used to value inflows
 * that have no price; it never replaces the FIFO cost of an outflow.
 */
final class FifoEngine
{
    private const EPSILON = 1e-9;

    /**
     * @param  iterable<Movement>  $movements  any order, any number of items
     * @param  callable(Movement): float  $referencePrice  base-currency value of one pure gram of the
     *                                                     movement's item on its date (see ReferencePrice)
     * @param  (callable(Movement): float)|null  $ceiling  upper bound of every unit cost the engine
     *                                                     derives itself (priced lines are never capped)
     * @return list<array{
     *     movement: Movement,
     *     value: float,
     *     unit_cost: float|null,
     *     cost: float,
     *     revenue: float,
     *     provisional: float,
     *     allocations: list<array{from: Movement|null, pweight: float, cost: float, backfilled: bool}>,
     *     after: array{pweight: float, value: float, average: float|null}
     * }>
     *                     one row per movement, items in id order and each item in replay order. value / unit_cost:
     *                     what an inflow added to stock; cost: what an outflow took out of it (FIFO);
     *                     after: the stock on hand right after the movement.
     */
    public static function run(iterable $movements, callable $referencePrice, ?callable $ceiling = null): array
    {
        // a unit cost the movement does not carry itself (average on hand, last sale or inflow
        // cost, reference price) — never above the ceiling
        $derive = function (Movement $m, ?float $unit) use ($referencePrice, $ceiling): float {
            $unit ??= $referencePrice($m);

            return $ceiling === null ? $unit : min($unit, $ceiling($m));
        };

        $byItem = [];
        foreach ($movements as $movement) {
            $byItem[$movement->itemId][] = $movement;
        }
        ksort($byItem);

        $results = [];
        foreach ($byItem as $itemMovements) {
            usort($itemMovements, fn (Movement $a, Movement $b) => $a->sortKey() <=> $b->sortKey());
            array_push($results, ...self::runItem($itemMovements, $derive));
        }

        return $results;
    }

    /**
     * @param  list<Movement>  $movements  one item, already in replay order
     * @param  \Closure(Movement, ?float): float  $derive
     */
    private static function runItem(array $movements, \Closure $derive): array
    {
        $results = [];
        $layers = [];   // oldest first: ['from' => Movement, 'pweight' => float, 'unit' => float]
        $pending = [];  // oldest first: ['result' => int, 'pweight' => float]
        $lastUnit = null;
        $lastSaleUnit = null;

        foreach ($movements as $i => $m) {
            $grams = max(0.0, $m->pweight);

            $results[$i] = [
                'movement' => $m,
                'value' => 0.0,
                'unit_cost' => null,
                'cost' => 0.0,
                'revenue' => $m->revenue,
                'provisional' => 0.0,
                'allocations' => [],
                'after' => null,
            ];

            if ($m->isIn()) {
                $unit = self::unitCost($m, $grams, $layers, $lastSaleUnit, $derive);

                $results[$i]['unit_cost'] = $unit;
                $results[$i]['value'] = $unit * $grams;

                // back-fill: the oldest uncovered outflows take these grams first
                $left = $grams;
                while ($left > self::EPSILON && $pending !== []) {
                    $take = min($left, $pending[0]['pweight']);
                    $owner = $pending[0]['result'];

                    $results[$owner]['allocations'][] = ['from' => $m, 'pweight' => $take, 'cost' => $take * $unit, 'backfilled' => true];
                    $results[$owner]['cost'] += $take * $unit;

                    $pending[0]['pweight'] -= $take;
                    $left -= $take;

                    if ($pending[0]['pweight'] <= self::EPSILON) {
                        array_shift($pending);
                    }
                }

                if ($left > self::EPSILON) {
                    $layers[] = ['from' => $m, 'pweight' => $left, 'unit' => $unit];
                }

                if ($grams > self::EPSILON) {
                    $lastUnit = $unit;
                }
            } else {
                $left = $grams;
                while ($left > self::EPSILON && $layers !== []) {
                    $take = min($left, $layers[0]['pweight']);

                    $results[$i]['allocations'][] = ['from' => $layers[0]['from'], 'pweight' => $take, 'cost' => $take * $layers[0]['unit'], 'backfilled' => false];
                    $results[$i]['cost'] += $take * $layers[0]['unit'];

                    $layers[0]['pweight'] -= $take;
                    $left -= $take;

                    if ($layers[0]['pweight'] <= self::EPSILON) {
                        array_shift($layers);
                    }
                }

                if ($left > self::EPSILON) {
                    $pending[] = ['result' => $i, 'pweight' => $left];
                }

                if ($m->kind === Movement::SALE && $grams - $left > self::EPSILON) {
                    $lastSaleUnit = $results[$i]['cost'] / ($grams - $left);
                }
            }

            $results[$i]['after'] = self::onHand($layers, $pending);
        }

        // shortfalls no later inflow covered: provisional cost
        foreach ($pending as $shortfall) {
            $owner = $shortfall['result'];
            $unit = $derive($movements[$owner], $lastUnit);

            $results[$owner]['allocations'][] = ['from' => null, 'pweight' => $shortfall['pweight'], 'cost' => $shortfall['pweight'] * $unit, 'backfilled' => false];
            $results[$owner]['cost'] += $shortfall['pweight'] * $unit;
            $results[$owner]['provisional'] += $shortfall['pweight'];
        }

        foreach ($results as &$result) {
            $m = $result['movement'];
            if ($m->revenueIncludesCost) {
                $result['revenue'] = $m->revenue + ($m->isIn() ? $result['value'] : $result['cost']);
            }
        }
        unset($result);

        return array_values($results);
    }

    private static function unitCost(Movement $m, float $grams, array $layers, ?float $lastSaleUnit, \Closure $derive): float
    {
        if ($m->value !== null) {
            return $grams > self::EPSILON ? $m->value / $grams : 0.0;
        }

        if ($m->kind === Movement::SALES_RETURN && $lastSaleUnit !== null) {
            return $derive($m, $lastSaleUnit);
        }

        $base = $derive($m, self::onHand($layers, [])['average']);

        return $grams > self::EPSILON ? $base + $m->making / $grams : $base;
    }

    /** @return array{pweight: float, value: float, average: float|null} */
    private static function onHand(array $layers, array $pending): array
    {
        $grams = 0.0;
        $value = 0.0;
        foreach ($layers as $layer) {
            $grams += $layer['pweight'];
            $value += $layer['pweight'] * $layer['unit'];
        }

        $short = 0.0;
        foreach ($pending as $shortfall) {
            $short += $shortfall['pweight'];
        }

        return [
            'pweight' => $grams - $short,
            'value' => $value,
            'average' => $grams > self::EPSILON ? $value / $grams : null,
        ];
    }
}
