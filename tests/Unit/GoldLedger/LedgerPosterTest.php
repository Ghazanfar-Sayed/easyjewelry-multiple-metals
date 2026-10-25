<?php

namespace Tests\Unit\GoldLedger;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerPoster;
use App\Support\GoldLedger\LedgerRefusedException;
use App\Support\GoldLedger\Plan\ConsumeSpec;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\Plan\RestoreSpec;
use App\Support\GoldLedger\SourceType;
use App\Support\GoldLedger\Store\MemoryLedgerStore;
use PHPUnit\Framework\TestCase;

/**
 * The FIFO engine (LedgerPoster) on the in-memory store, without a database:
 * vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/GoldLedger
 *
 * Plans are built by hand here; the mappers that build them from the documents are covered by
 * tests/Feature/GoldLedger.
 */
class LedgerPosterTest extends TestCase
{
    private const GOLD = ItemMetal::GOLD;

    private MemoryLedgerStore $store;

    protected function setUp(): void
    {
        $this->store = new MemoryLedgerStore;
    }

    private function poster(bool $enforce = true): LedgerPoster
    {
        return new LedgerPoster($this->store, $enforce, today: '2026-10-25');
    }

    /** A Fix purchase: $pure grams at $rate per pure gram (one priced layer). */
    private function bill(int $id, string $date, float $pure, float $rate, float $purity = 1.0): PostingPlan
    {
        $plan = new PostingPlan(SourceType::BILL, $id, $date);
        $plan->layers[] = new LayerSpec(
            Ledger::POOL_PRICED, self::GOLD, 7, Dec::weight($pure), Dec::weight($pure / $purity), Dec::purity($purity),
            Dec::amount($pure * $rate), lineTable: 'tbl_bill_details', lineId: $id * 10, sortKey: '1'
        );

        return $plan;
    }

    /** A Fix sale of $pure grams at $rate per pure gram. */
    private function invoice(int $id, string $date, float $pure, float $rate, float $purity = 1.0): PostingPlan
    {
        $plan = new PostingPlan(SourceType::INVOICE, $id, $date);
        $plan->consumptions[] = new ConsumeSpec(
            Ledger::POOL_PRICED, self::GOLD, 7, Dec::weight($pure), Dec::weight($pure / $purity), Dec::purity($purity),
            EventKind::FIX_SALE, Dec::amount($pure * $rate), refusable: true, lineTable: 'tbl_invoice_details', lineId: $id * 10
        );

        return $plan;
    }

    private function sync(PostingPlan $plan, bool $enforce = true): array
    {
        return $this->poster($enforce)->sync($plan);
    }

    private function activeLayers(int $poolKind = Ledger::POOL_PRICED): array
    {
        $rows = array_values(array_filter($this->store->layers, fn ($l) => $l['status'] === Ledger::ACTIVE && $l['pool_kind'] === $poolKind));
        usort($rows, fn ($a, $b) => [$a['layer_date'], $a['sort_key'], $a['id']] <=> [$b['layer_date'], $b['sort_key'], $b['id']]);

        return $rows;
    }

    private function activeEvents(int $kind): array
    {
        return array_values(array_filter($this->store->events, fn ($e) => $e['status'] === Ledger::ACTIVE && $e['event_kind'] === $kind));
    }

    private function assertDec(string $expected, $actual, string $message = ''): void
    {
        $this->assertTrue(Dec::amount($expected)->isEqualTo($actual), $message.' expected '.$expected.', got '.$actual);
    }

    // ------------------------------------------------------------------ FIFO

    /** The spec example: A 100 g @100, B 200 g @105, C 100 g @110, sell 150 g → 15,250. */
    public function test_a_sale_consumes_the_oldest_layers_first(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->bill(2, '2026-01-02', 200, 105));
        $this->sync($this->bill(3, '2026-01-03', 100, 110));
        $this->sync($this->invoice(4, '2026-01-04', 150, 120));

        $sale = $this->activeEvents(EventKind::FIX_SALE)[0];
        $this->assertDec('15250', $sale['cost']);
        $this->assertDec('18000', $sale['revenue']);
        $this->assertDec('2750', $sale['realized']);

        $allocations = $this->store->allocationsOfEvent($sale['id']);
        $this->assertCount(2, $allocations);
        $this->assertDec('100', $allocations[0]['qty']);
        $this->assertDec('10000', $allocations[0]['cost']);
        $this->assertDec('50', $allocations[1]['qty']);
        $this->assertDec('5250', $allocations[1]['cost']);

        $layers = $this->activeLayers();
        $this->assertDec('0', $layers[0]['remaining_qty']);
        $this->assertDec('0', $layers[0]['remaining_cost']);
        $this->assertDec('150', $layers[1]['remaining_qty']);
        $this->assertDec('15750', $layers[1]['remaining_cost']);
        $this->assertDec('100', $layers[2]['remaining_qty']);
        $this->assertDec('11000', $layers[2]['remaining_cost']);

        // original purchase rates are never touched
        $this->assertDec('100', $layers[0]['unit_cost']);
        $this->assertDec('105', $layers[1]['unit_cost']);
        $this->assertDec('110', $layers[2]['unit_cost']);
    }

    public function test_pure_weight_normalises_different_purities(): void
    {
        // 100 g of 18K (75 g pure) at 100 per pure gram, 100 g of 22K (91.67 g pure) at 104
        $this->sync($this->bill(1, '2026-01-01', 75, 100, 0.75));
        $this->sync($this->bill(2, '2026-01-02', 91.67, 104, 0.9167));
        // 100 g gross of 21K = 87.5 g pure sold at 110
        $this->sync($this->invoice(3, '2026-01-03', 87.5, 110, 0.875));

        $sale = $this->activeEvents(EventKind::FIX_SALE)[0];
        // 75 × 100 + 12.5 × 104
        $this->assertDec('8800', $sale['cost']);
        $this->assertDec('9625', $sale['revenue']);
        $this->assertDec('825', $sale['realized']);
        $this->assertDec('79.17', $this->activeLayers()[1]['remaining_qty']);
    }

    public function test_a_sale_short_of_priced_gold_is_refused_and_writes_nothing_of_its_own(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));

        try {
            $this->sync($this->invoice(2, '2026-01-02', 120, 120));
            $this->fail('the sale should have been refused');
        } catch (LedgerRefusedException $e) {
            $this->assertStringContainsString('Invoice #2 needs 120.000 g', $e->getMessage());
            $this->assertStringContainsString('only 100.000 g', $e->getMessage());
        }

        $this->assertSame([], $this->activeEvents(EventKind::FIX_SALE));
        $this->assertDec('100', $this->activeLayers()[0]['remaining_qty']);
    }

    public function test_gold_priced_after_the_sale_date_does_not_cover_it(): void
    {
        $this->sync($this->bill(1, '2026-02-01', 100, 100));

        $this->expectException(LedgerRefusedException::class);
        $this->expectExceptionMessage('100.000 g more is priced after that date');
        $this->sync($this->invoice(2, '2026-01-15', 50, 120));
    }

    public function test_the_rebuild_records_an_uncovered_sale_instead_of_refusing_it(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100), false);
        $this->sync($this->invoice(2, '2026-01-02', 120, 120), false);

        $sale = $this->activeEvents(EventKind::FIX_SALE)[0];
        $this->assertDec('20', $sale['uncovered_qty']);
        $this->assertDec('10000', $sale['cost']);
        // realized only on the 100 covered grams: 12,000 − 10,000
        $this->assertDec('2000', $sale['realized']);
        $this->assertSame(ExceptionKind::UNCOVERED_GOLD, array_values($this->store->exceptions)[0]['kind']);
    }

    public function test_two_sales_never_consume_the_same_grams(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-02', 60, 120));

        $this->expectException(LedgerRefusedException::class);
        $this->sync($this->invoice(3, '2026-01-02', 60, 120));
    }

    public function test_an_unchanged_document_is_not_reposted(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $result = $this->sync($this->bill(1, '2026-01-01', 100, 100));

        $this->assertFalse($result['changed']);
        $this->assertCount(1, $this->store->postings);
    }

    // ------------------------------------------------------------------ reversals

    public function test_deleting_a_sale_restores_exactly_the_layers_it_took(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->bill(2, '2026-01-02', 200, 105));
        $this->sync($this->invoice(3, '2026-01-03', 150, 120));

        $this->sync(new PostingPlan(SourceType::INVOICE, 3, '2026-01-03'));

        $layers = $this->activeLayers();
        $this->assertDec('100', $layers[0]['remaining_qty']);
        $this->assertDec('10000', $layers[0]['remaining_cost']);
        $this->assertDec('200', $layers[1]['remaining_qty']);
        $this->assertDec('21000', $layers[1]['remaining_cost']);
        $this->assertSame([], $this->activeEvents(EventKind::FIX_SALE));

        $reversal = array_values(array_filter($this->store->postings, fn ($p) => $p['kind'] === Ledger::REVERSE));
        $this->assertCount(1, $reversal);
        foreach ($this->store->allocations as $allocation) {
            $this->assertSame(Ledger::REVERSED, $allocation['status']);
            $this->assertSame($reversal[0]['id'], $allocation['reversed_by_posting_id']);
        }
    }

    public function test_deleting_an_unused_purchase_reverses_its_layer(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync(new PostingPlan(SourceType::BILL, 1, '2026-01-01'));

        $this->assertSame([], $this->activeLayers());
    }

    public function test_deleting_a_purchase_whose_gold_was_sold_is_refused(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-05', 60, 120));

        $this->expectException(LedgerRefusedException::class);
        $this->expectExceptionMessage('already taken out by Invoice #2 on 05/01/2026');
        $this->sync(new PostingPlan(SourceType::BILL, 1, '2026-01-01'));
    }

    public function test_cutting_a_purchase_below_what_was_sold_is_refused(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-05', 60, 120));

        $this->expectException(LedgerRefusedException::class);
        $this->sync($this->bill(1, '2026-01-01', 50, 100));
    }

    public function test_reweighing_a_purchase_above_what_was_sold_keeps_the_sale_on_it(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-05', 60, 120));
        $this->sync($this->bill(1, '2026-01-01', 80, 100));

        $layer = $this->activeLayers()[0];
        $this->assertDec('80', $layer['qty']);
        $this->assertDec('20', $layer['remaining_qty']);
        $this->assertDec('2000', $layer['remaining_cost']);

        $sale = $this->activeEvents(EventKind::FIX_SALE)[0];
        $this->assertDec('6000', $sale['cost']);
        $this->assertSame([], $this->activeEvents(EventKind::GOLD_COST_ADJUSTMENT));
    }

    public function test_repricing_a_purchase_whose_gold_was_sold_posts_a_cost_adjustment(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-05', 60, 120));
        $this->sync($this->bill(1, '2026-01-01', 100, 102));

        // the sale keeps its frozen cost; the 60 g × 2 difference is a separate, dated adjustment
        $sale = $this->activeEvents(EventKind::FIX_SALE)[0];
        $this->assertDec('6000', $sale['cost']);

        $adjustment = $this->activeEvents(EventKind::GOLD_COST_ADJUSTMENT)[0];
        $this->assertDec('120', $adjustment['cost']);
        $this->assertDec('-120', $adjustment['realized']);
        $this->assertSame('2026-10-25', $adjustment['event_date']);
        $this->assertSame($sale['id'], $adjustment['related_event_id']);

        $layer = $this->activeLayers()[0];
        $this->assertDec('40', $layer['remaining_qty']);
        $this->assertDec('4080', $layer['remaining_cost']);

        // repricing back removes the adjustment again
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->assertSame([], $this->activeEvents(EventKind::GOLD_COST_ADJUSTMENT));
        $this->assertDec('4000', $this->activeLayers()[0]['remaining_cost']);
    }

    public function test_in_soft_mode_a_taken_back_purchase_is_recorded_not_refused(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100), false);
        $this->sync($this->invoice(2, '2026-01-05', 60, 120), false);
        $this->sync(new PostingPlan(SourceType::BILL, 1, '2026-01-01'), false);

        $orphaned = array_values(array_filter($this->store->layers, fn ($l) => $l['status'] === Ledger::ORPHANED));
        $this->assertCount(1, $orphaned);
        $this->assertSame(ExceptionKind::ORPHANED, array_values($this->store->exceptions)[0]['kind']);
    }

    // ------------------------------------------------------------------ gold trading P&L

    public function test_a_gold_price_fall_realises_a_loss(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-02', 40, 95));

        $this->assertDec('-200', $this->activeEvents(EventKind::FIX_SALE)[0]['realized']);
    }

    public function test_a_partial_sale_leaves_the_rest_of_the_layer_at_its_original_cost(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-02', 33.333, 110));

        $layer = $this->activeLayers()[0];
        $this->assertDec('66.667', $layer['remaining_qty']);
        $this->assertDec('6666.7', $layer['remaining_cost']);
        $this->assertDec('3333.3', $this->activeEvents(EventKind::FIX_SALE)[0]['cost']);
    }

    public function test_a_sales_return_restores_the_original_fifo_cost(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->bill(2, '2026-01-02', 200, 105));
        $this->sync($this->invoice(3, '2026-01-03', 150, 120));

        // 30 g of the 150 g come back, refunded at the sale price
        $return = new PostingPlan(SourceType::SALES_RETURN, 4, '2026-01-10');
        $return->restores[] = new RestoreSpec(
            Ledger::POOL_PRICED, self::GOLD, 7, Dec::weight(30), Dec::weight(30), Dec::purity(1), Dec::amount(3600),
            EventKind::SALES_RETURN, EventKind::FIX_SALE, SourceType::INVOICE, 3
        );
        $return->dependsOn[] = [SourceType::INVOICE, 3];
        $this->sync($return);

        // the sale's average FIFO cost was 15,250 / 150 = 101.6667: 30 g = 3,050
        $event = $this->activeEvents(EventKind::SALES_RETURN)[0];
        $this->assertDec('-3600', $event['revenue']);
        $this->assertDec('-3050', $event['cost']);
        $this->assertDec('-550', $event['realized']);

        $restored = array_values(array_filter($this->activeLayers(), fn ($l) => $l['cost_basis'] === Ledger::BASIS_RESTORED));
        $this->assertCount(2, $restored);
        $this->assertDec('20', $restored[0]['qty']);
        $this->assertDec('2000', $restored[0]['cost']);
        $this->assertDec('10', $restored[1]['qty']);
        $this->assertDec('1050', $restored[1]['cost']);

        // realized net of the return = 2,750 − 550 = 2,200 = 120 g × 120 − (15,250 − 3,050)
        $total = Dec::zero();
        foreach ([...$this->activeEvents(EventKind::FIX_SALE), ...$this->activeEvents(EventKind::SALES_RETURN)] as $e) {
            $total = $total->plus($e['realized']);
        }
        $this->assertDec('2200', $total);
    }

    public function test_a_return_cannot_restore_more_than_its_sale_took(): void
    {
        $this->sync($this->bill(1, '2026-01-01', 100, 100));
        $this->sync($this->invoice(2, '2026-01-03', 10, 120));

        $return = new PostingPlan(SourceType::SALES_RETURN, 5, '2026-01-10');
        $return->restores[] = new RestoreSpec(
            Ledger::POOL_PRICED, self::GOLD, 7, Dec::weight(15), Dec::weight(15), Dec::purity(1), Dec::amount(1800),
            EventKind::SALES_RETURN, EventKind::FIX_SALE, SourceType::INVOICE, 2
        );
        $this->sync($return);

        // 10 g at their sale cost, 5 g unlinked at the refund price (no P&L on those)
        $event = $this->activeEvents(EventKind::SALES_RETURN)[0];
        $this->assertDec('-1600', $event['cost']);
        $this->assertDec('-200', $event['realized']);
        $this->assertSame(ExceptionKind::UNLINKED_RETURN, array_values($this->store->exceptions)[0]['kind']);
    }

    // ------------------------------------------------------------------ making

    private function piece(int $billId, string $barcode, float $gross, float $making): PostingPlan
    {
        $plan = new PostingPlan(SourceType::BILL, $billId, '2026-01-01');
        $plan->layers[] = new LayerSpec(
            Ledger::POOL_MAKING, self::GOLD, 9, Dec::weight($gross), Dec::weight($gross), Dec::purity(0.75), Dec::amount($making),
            barcode: $barcode, sortKey: $barcode
        );

        return $plan;
    }

    private function sellPiece(int $invoiceId, string $barcode, float $gross, float $making): PostingPlan
    {
        $plan = new PostingPlan(SourceType::INVOICE, $invoiceId, '2026-02-01');
        $plan->consumptions[] = new ConsumeSpec(
            Ledger::POOL_MAKING, self::GOLD, 9, Dec::weight($gross), Dec::weight($gross), Dec::purity(0.75),
            EventKind::MAKING_SALE, Dec::amount($making), ConsumeSpec::MODE_BARCODE, barcode: $barcode
        );

        return $plan;
    }

    public function test_making_profit_is_making_revenue_less_the_piece_making_cost(): void
    {
        $this->sync($this->piece(1, '000001', 100, 300));     // 100 g at 3 / g
        $this->sync($this->sellPiece(2, '000001', 100, 500)); // sold at 5 / g

        $event = $this->activeEvents(EventKind::MAKING_SALE)[0];
        $this->assertDec('500', $event['revenue']);
        $this->assertDec('300', $event['cost']);
        $this->assertDec('200', $event['realized']);
    }

    public function test_discounted_making_below_cost_is_a_making_loss(): void
    {
        $this->sync($this->piece(1, '000001', 100, 300));
        $this->sync($this->sellPiece(2, '000001', 100, 250));

        $this->assertDec('-50', $this->activeEvents(EventKind::MAKING_SALE)[0]['realized']);
    }

    public function test_each_piece_carries_its_own_making_cost(): void
    {
        $this->sync($this->piece(1, '000001', 10, 30));
        $this->sync($this->piece(2, '000002', 10, 80));
        $this->sync($this->sellPiece(3, '000002', 10, 100));

        $this->assertDec('80', $this->activeEvents(EventKind::MAKING_SALE)[0]['cost']);
        $this->assertDec('10', $this->activeLayers(Ledger::POOL_MAKING)[0]['remaining_qty']);
    }

    public function test_weight_stock_making_is_fifo_in_gross_grams_and_never_refused(): void
    {
        foreach ([[1, 100, 200], [2, 100, 400]] as [$id, $gross, $making]) {
            $plan = new PostingPlan(SourceType::BILL, $id, '2026-01-0'.$id);
            $plan->layers[] = new LayerSpec(Ledger::POOL_MAKING, self::GOLD, 5, Dec::weight($gross), Dec::weight($gross), Dec::purity(0.916), Dec::amount($making));
            $this->sync($plan);
        }

        $sale = new PostingPlan(SourceType::INVOICE, 3, '2026-01-05');
        $sale->consumptions[] = new ConsumeSpec(Ledger::POOL_MAKING, self::GOLD, 5, Dec::weight(250), Dec::weight(250), Dec::purity(0.916), EventKind::MAKING_SALE, Dec::amount(1000));
        $this->sync($sale);

        // 100 g at 2 + 100 g at 4 + 50 g not covered, costed at the last making cost (4)
        $event = $this->activeEvents(EventKind::MAKING_SALE)[0];
        $this->assertDec('800', $event['cost']);
        $this->assertDec('50', $event['uncovered_qty']);
        $this->assertSame('deemed', $event['flags']);
        $this->assertDec('200', $event['realized']);
    }

    public function test_gold_and_making_of_one_line_are_two_separate_results(): void
    {
        // the spec's jewellery example: 100 g gross 18K, 75 g pure bought at 100, sold at 105;
        // making bought at 3 / g, sold at 5 / g
        $buy = $this->bill(1, '2026-01-01', 75, 100, 0.75);
        $buy->layers[] = new LayerSpec(Ledger::POOL_MAKING, self::GOLD, 7, Dec::weight(100), Dec::weight(100), Dec::purity(0.75), Dec::amount(300), barcode: '000009');
        $this->sync($buy);

        $sell = $this->invoice(2, '2026-01-02', 75, 105, 0.75);
        $sell->consumptions[] = new ConsumeSpec(Ledger::POOL_MAKING, self::GOLD, 7, Dec::weight(100), Dec::weight(100), Dec::purity(0.75), EventKind::MAKING_SALE, Dec::amount(500), ConsumeSpec::MODE_BARCODE, barcode: '000009');
        $this->sync($sell);

        $this->assertDec('375', $this->activeEvents(EventKind::FIX_SALE)[0]['realized']);
        $this->assertDec('200', $this->activeEvents(EventKind::MAKING_SALE)[0]['realized']);
        // the making cost never reached the gold result and vice versa
        $this->assertDec('7500', $this->activeEvents(EventKind::FIX_SALE)[0]['cost']);
        $this->assertDec('300', $this->activeEvents(EventKind::MAKING_SALE)[0]['cost']);
    }

    public function test_an_exchange_carries_the_making_of_what_it_took_out(): void
    {
        $this->sync($this->piece(1, '000001', 50, 150));

        $exchange = new PostingPlan(SourceType::EXCHANGE, 2, '2026-01-05');
        $exchange->consumptions[] = new ConsumeSpec(Ledger::POOL_MAKING, self::GOLD, 9, Dec::weight(50), Dec::weight(50), Dec::purity(0.75), EventKind::MAKING_EXCHANGE_OUT, Dec::zero(), ConsumeSpec::MODE_BARCODE, barcode: '000001', carryGroup: 'x');
        foreach (['000010' => 30, '000011' => 18] as $barcode => $gross) {
            $exchange->layers[] = new LayerSpec(Ledger::POOL_MAKING, self::GOLD, 9, Dec::weight($gross), Dec::weight($gross), Dec::purity(0.75), null, barcode: $barcode, carryGroup: 'x');
        }
        $this->sync($exchange);

        $new = array_values(array_filter($this->activeLayers(Ledger::POOL_MAKING), fn ($l) => $l['cost_basis'] === Ledger::BASIS_CARRIED));
        $this->assertDec('93.75', $new[0]['cost']);
        $this->assertDec('56.25', $new[1]['cost']);
        $this->assertDec('0', $this->activeEvents(EventKind::MAKING_EXCHANGE_OUT)[0]['realized']);
    }

    // ------------------------------------------------------------------ obligations

    public function test_unfix_weight_is_an_obligation_matched_by_the_fixing_that_settles_it(): void
    {
        $sale = new PostingPlan(SourceType::INVOICE, 1, '2026-01-01', party: 3);
        $sale->obligations[] = new ObligationSpec(3, self::GOLD, Dec::weight(100), ObligationSpec::UNFIX_SALE);
        $this->sync($sale);

        $this->sync($this->bill(9, '2026-01-01', 200, 100));

        // the customer fixes 60 g: a sell fixing realises gold P&L and settles 60 g of the 100 g
        $fixing = new PostingPlan(SourceType::FIXING, 2, '2026-01-10', party: 3, rank: SourceType::rank(SourceType::FIXING, false));
        $fixing->consumptions[] = new ConsumeSpec(Ledger::POOL_PRICED, self::GOLD, 0, Dec::weight(60), Dec::weight(60), Dec::purity(1), EventKind::SELL_FIXING, Dec::amount(6600), refusable: true);
        $fixing->obligations[] = new ObligationSpec(3, self::GOLD, Dec::weight(-60), ObligationSpec::SELL_FIXING);
        $this->sync($fixing);

        $this->assertDec('600', $this->activeEvents(EventKind::SELL_FIXING)[0]['realized']);

        $matches = $this->store->matches['3:'.self::GOLD];
        $this->assertCount(1, $matches);
        $this->assertDec('60', $matches[0]['qty']);

        $balance = Dec::zero(Dec::WEIGHT);
        foreach ($this->store->activeObligations(3, self::GOLD) as $o) {
            $balance = $balance->plus($o['qty']);
        }
        $this->assertDec('40', $balance);
    }
}
