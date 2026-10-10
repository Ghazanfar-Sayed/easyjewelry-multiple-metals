<?php

namespace Tests\Unit\Fifo;

use App\Support\Fifo\FifoEngine;
use App\Support\Fifo\Movement;
use PHPUnit\Framework\TestCase;

/**
 * FifoEngine without a database:
 * vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/Fifo/FifoEngineTest.php
 */
class FifoEngineTest extends TestCase
{
    private const MARKET = 500.0;

    private function replay(array $movements): array
    {
        return FifoEngine::run($movements, fn (Movement $m) => self::MARKET);
    }

    private function buy(string $date, float $g, float $unit, int $line): Movement
    {
        return new Movement(1, $date, Movement::PURCHASE, $g, value: $g * $unit, documentId: $line, lineId: $line);
    }

    private function sell(string $date, float $g, float $price, int $line, string $kind = Movement::SALE): Movement
    {
        return new Movement(1, $date, $kind, $g, revenue: $g * $price, documentId: $line, lineId: $line);
    }

    /** The worked example: two layers, a sale spanning both, a cheaper purchase, a second sale. */
    public function test_worked_example(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 5, 1000, 1),
            $this->buy('2026-01-02', 5, 1050, 2),
            $this->sell('2026-01-03', 6, 1200, 3),
            $this->buy('2026-01-04', 4, 900, 4),
            $this->sell('2026-01-05', 5, 1200, 5),
        ]);

        $this->assertEqualsWithDelta(6050, $rows[2]['cost'], 1e-6);
        $this->assertCount(2, $rows[2]['allocations']);
        $this->assertEqualsWithDelta(5000, $rows[2]['allocations'][0]['cost'], 1e-6);
        $this->assertEqualsWithDelta(1050, $rows[2]['allocations'][1]['cost'], 1e-6);
        $this->assertEqualsWithDelta(5100, $rows[4]['cost'], 1e-6);

        $averages = array_map(fn ($r) => $r['after']['average'], $rows);
        foreach ([1000, 1025, 1050, 975, 900] as $i => $expected) {
            $this->assertEqualsWithDelta($expected, $averages[$i], 1e-6);
        }

        $this->assertEqualsWithDelta(3, $rows[4]['after']['pweight'], 1e-9);
        $this->assertEqualsWithDelta(2700, $rows[4]['after']['value'], 1e-6);

        // purchases 13,850 = COGS 11,150 + stock left 2,700
        $in = array_sum(array_map(fn ($r) => $r['value'], $rows));
        $out = array_sum(array_map(fn ($r) => $r['cost'], $rows));
        $this->assertEqualsWithDelta(13850, $in, 1e-6);
        $this->assertEqualsWithDelta(11150, $out, 1e-6);
        $this->assertEqualsWithDelta(13200, $rows[2]['revenue'] + $rows[4]['revenue'], 1e-6);
    }

    public function test_same_day_inflows_are_replayed_before_outflows(): void
    {
        $rows = $this->replay([
            $this->sell('2026-01-01', 2, 1200, 1),
            $this->buy('2026-01-01', 2, 1000, 9),
        ]);

        $this->assertSame(Movement::PURCHASE, $rows[0]['movement']->kind);
        $this->assertEqualsWithDelta(2000, $rows[1]['cost'], 1e-6);
        $this->assertEqualsWithDelta(0, $rows[1]['provisional'], 1e-9);
    }

    public function test_oversell_is_back_filled_by_the_next_inflow(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 2, 1000, 1),
            $this->sell('2026-01-02', 5, 1200, 2),
            $this->buy('2026-01-03', 10, 1100, 3),
        ]);

        // 2 g from the first layer, 3 g back-filled from the later purchase
        $this->assertEqualsWithDelta(2000 + 3300, $rows[1]['cost'], 1e-6);
        $this->assertTrue($rows[1]['allocations'][1]['backfilled']);
        $this->assertEqualsWithDelta(0, $rows[1]['provisional'], 1e-9);
        $this->assertEqualsWithDelta(-3, $rows[1]['after']['pweight'], 1e-9);
        // the later purchase only adds the 7 g left after covering the shortfall
        $this->assertEqualsWithDelta(7, $rows[2]['after']['pweight'], 1e-9);
        $this->assertEqualsWithDelta(7700, $rows[2]['after']['value'], 1e-6);
    }

    public function test_uncovered_oversell_is_provisional_at_the_last_inflow_cost(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 2, 1000, 1),
            $this->sell('2026-01-02', 5, 1200, 2),
        ]);

        $this->assertEqualsWithDelta(3, $rows[1]['provisional'], 1e-9);
        $this->assertEqualsWithDelta(5000, $rows[1]['cost'], 1e-6);
        $this->assertNull($rows[1]['allocations'][1]['from']);
    }

    public function test_uncovered_oversell_without_any_inflow_uses_the_market_rate(): void
    {
        $rows = $this->replay([$this->sell('2026-01-02', 4, 1200, 1)]);

        $this->assertEqualsWithDelta(4 * self::MARKET, $rows[0]['cost'], 1e-6);
        $this->assertEqualsWithDelta(4, $rows[0]['provisional'], 1e-9);
    }

    public function test_unpriced_inflow_enters_at_the_average_on_hand_or_the_market_rate(): void
    {
        $rows = $this->replay([
            new Movement(1, '2026-01-01', Movement::OPENING, 4, documentId: 1, lineId: 1),        // nothing on hand: market
            $this->buy('2026-01-02', 4, 700, 2),                                                     // avg now 600
            new Movement(1, '2026-01-03', Movement::EXCHANGE_IN, 2, documentId: 3, lineId: 3),    // at the 600 average
            new Movement(1, '2026-01-04', Movement::PURCHASE, 2, making: 100, documentId: 4, lineId: 4), // unpriced bill: avg + making
        ]);

        $this->assertEqualsWithDelta(self::MARKET, $rows[0]['unit_cost'], 1e-6);
        $this->assertEqualsWithDelta(600, $rows[2]['unit_cost'], 1e-6);
        $this->assertEqualsWithDelta(600 * 2 + 100, $rows[3]['value'], 1e-6);
    }

    public function test_sales_return_re_enters_at_the_last_sale_cost(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 5, 1000, 1),
            $this->buy('2026-01-02', 5, 1100, 2),
            $this->sell('2026-01-03', 6, 1200, 3),   // cost 6,100 → 1,016.67/g
            new Movement(1, '2026-01-04', Movement::SALES_RETURN, 3, revenue: 3600, documentId: 4, lineId: 4),
        ]);

        $this->assertEqualsWithDelta(6100 / 6, $rows[3]['unit_cost'], 1e-6);
        $this->assertEqualsWithDelta(3050, $rows[3]['value'], 1e-6);
        $this->assertEqualsWithDelta(3600, $rows[3]['revenue'], 1e-6);
    }

    public function test_settlement_outflows_consume_layers_like_sales(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 5, 1000, 1),
            $this->buy('2026-01-02', 5, 1050, 2),
            $this->sell('2026-01-03', 6, 0, 3, Movement::PAYMENT),
            $this->sell('2026-01-04', 2, 1200, 4),
        ]);

        $this->assertEqualsWithDelta(6050, $rows[2]['cost'], 1e-6);
        $this->assertEqualsWithDelta(2100, $rows[3]['cost'], 1e-6);
    }

    public function test_unpriced_wholesale_sale_revenue_includes_its_fifo_cost(): void
    {
        $rows = $this->replay([
            $this->buy('2026-01-01', 10, 1000, 1),
            new Movement(1, '2026-01-02', Movement::SALE, 2, revenue: 150, revenueIncludesCost: true, documentId: 2, lineId: 2),
        ]);

        $this->assertEqualsWithDelta(2000, $rows[1]['cost'], 1e-6);
        $this->assertEqualsWithDelta(2150, $rows[1]['revenue'], 1e-6);
    }

    /** A nominal-weight purchase (0.001 g for 1,200) must not price a large unpriced inflow. */
    public function test_derived_unit_costs_are_capped_but_priced_lines_are_not(): void
    {
        $rows = FifoEngine::run([
            $this->buy('2026-01-01', 0.001, 1_200_000, 1),
            new Movement(1, '2026-01-02', Movement::EXCHANGE_IN, 49, documentId: 2, lineId: 2),
            $this->sell('2026-01-03', 1, 1200, 3),
        ], fn (Movement $m) => self::MARKET, fn (Movement $m) => 2 * self::MARKET);

        $this->assertEqualsWithDelta(1_200_000, $rows[0]['unit_cost'], 1e-6);
        $this->assertEqualsWithDelta(2 * self::MARKET, $rows[1]['unit_cost'], 1e-6);
        // 0.001 g at its real price + 0.999 g at the capped unit
        $this->assertEqualsWithDelta(1200 + 0.999 * 2 * self::MARKET, $rows[2]['cost'], 1e-6);
    }

    public function test_items_are_independent_pools(): void
    {
        $rows = FifoEngine::run([
            new Movement(2, '2026-01-01', Movement::PURCHASE, 1, value: 50),
            new Movement(1, '2026-01-01', Movement::PURCHASE, 1, value: 10),
            new Movement(2, '2026-01-02', Movement::SALE, 1),
            new Movement(1, '2026-01-02', Movement::SALE, 1),
        ], fn () => 0.0);

        $this->assertSame([1, 1, 2, 2], array_map(fn ($r) => $r['movement']->itemId, $rows));
        $this->assertEqualsWithDelta(10, $rows[1]['cost'], 1e-9);
        $this->assertEqualsWithDelta(50, $rows[3]['cost'], 1e-9);
    }
}
