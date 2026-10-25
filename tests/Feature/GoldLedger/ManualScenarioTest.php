<?php

namespace Tests\Feature\GoldLedger;

use App\Services\GoldLedger\Reports\GoldBusinessSummaryService;
use App\Services\GoldLedger\Reports\GoldTradingPnlService;
use App\Services\GoldLedger\Reports\InventoryValuationService;
use App\Services\GoldLedger\Reports\LedgerFilters;
use App\Services\GoldLedger\Reports\MakingPnlService;
use App\Services\GoldLedger\Reports\ObligationService;
use App\Services\GoldLedger\VerifyService;
use App\Services\MetalRevaluationWriter;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * The manual test scenario of docs/gold-ledger-test-scenario.html, replayed with the rows the
 * Filament entry pages store for it, so every expected figure printed in that page is the one
 * the ledger really produces. Change the scenario there and here together.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/ManualScenarioTest.php
 */
class ManualScenarioTest extends GoldLedgerTestCase
{
    private int $supplier;

    private int $retail;

    private int $wholesale;

    private array $docs = [];

    private function as(int $party): void
    {
        $this->party = $party;
    }

    private function scenario(): void
    {
        // the page assumes a database without documents: the stock already in the shared dev
        // database (rolled back with everything else) must not count as the scenario's
        DB::table('tbl_item_nonbarcode')->delete();
        DB::table('tbl_item_barcode')->delete();

        $this->supplier = $this->party;
        $this->retail = (int) DB::table('tbl_party')->insertGetId(['type' => 1, 'party_name' => 'Scenario retail customer', 'contact_number' => 'SC'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'metal_opening_balance' => 0, 'currency_opening_balance' => 0, 'metal_opening_creditdebit' => 1, 'currency_opening_creditdebit' => 1]);
        $this->wholesale = (int) DB::table('tbl_party')->insertGetId(['type' => 2, 'party_name' => 'Scenario wholesale customer', 'contact_number' => 'SC'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'metal_opening_balance' => 0, 'currency_opening_balance' => 0, 'metal_opening_creditdebit' => 1, 'currency_opening_creditdebit' => 1]);

        // stand-ins (inside the rolled-back transaction) for the existing items the page uses:
        // 24kFORSALE (24-9999, purity 1.000), 22K Test (22, 0.916) and 18KR (18, 0.750, barcode pieces)
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24-9999');
        $chain = $this->item(2, ItemMetal::GOLD, 0.916, '22');
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $this->docs['items'] = compact('bar', 'chain', 'ring');

        // Step 1 — opening 01/10: 50 g bar at 95.00 per pure gram
        $this->sync(SourceType::OPENING, $this->docs['opening'] = $this->opening('2026-10-01', [[$bar, 50, 50, 0]], 95.00));

        // Steps 2–5 — purchases (the gold of a retail line = subtotal − making)
        $this->as($this->supplier);
        $this->sync(SourceType::BILL, $this->docs['bill1'] = $this->bill('2026-10-03', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $this->docs['bill2'] = $this->bill('2026-10-05', [[$bar, 200, 200, 21000, 0]]));
        $this->sync(SourceType::BILL, $this->docs['bill3'] = $this->bill('2026-10-06', [[$ring, 10, 7.5, 750, 40, [10]], [$ring, 20, 15, 1500, 80, [20]]]));
        $this->sync(SourceType::BILL, $this->docs['bill4'] = $this->bill('2026-10-07', [[$chain, 100, 91.6, 0, 300]], fix: false));
        [$smallRing, $bigRing] = $this->piecesOf($this->docs['bill3']);

        // Steps 6–8 — sales
        $this->as($this->retail);
        $this->sync(SourceType::INVOICE, $this->docs['invA'] = $this->invoice('2026-10-10', [[$bar, 150, 150, 18000, 0]]));
        $this->sync(SourceType::INVOICE, $this->docs['invB'] = $this->invoice('2026-10-12', [[$ring, 20, 15, 1875, 140, $bigRing]]));
        $this->as($this->wholesale);
        $this->sync(SourceType::INVOICE, $this->docs['invC'] = $this->invoice('2026-10-15', [[$chain, 50, 45.8, 0, 250]], fix: false));

        // Steps 9–10 — fixings 18/10
        $this->sync(SourceType::FIXING, $this->docs['sell'] = $this->fixing('2026-10-18', 1, 30, 3660));
        $this->as($this->supplier);
        $this->sync(SourceType::FIXING, $this->docs['buy'] = $this->fixing('2026-10-18', 0, 60, 7080));

        // Step 11 — 10 g of the bar sold on invoice A come back at the sale price
        $this->as($this->retail);
        $this->sync(SourceType::SALES_RETURN, $this->docs['return'] = $this->salesReturn('2026-10-20', [[$bar, 10, 10, 1200, 0]], $this->docs['invA']));

        // Step 12 — the wholesale customer pays the 15.8 g still owed in fine gold
        $main = (int) DB::table('tbl_transaction_metal_main')->insertGetId(['transactionrefnumber' => '', 'type' => 2, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0, 'date' => '2026-10-22', 'party' => $this->wholesale, 'to_party' => 0, 'memo' => '', 'branch' => $this->branch, 'creator' => 0]);
        DB::table('tbl_transaction_metal')->insert(['transaction_metal_id' => $main, 'transactionrefnumber' => '', 'type' => 2, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0, 'date' => '2026-10-22', 'party' => $this->wholesale, 'to_party' => 0, 'memo' => '', 'item_id' => $bar, 'purity' => 1, 'quantity' => 1, 'gweight' => 15.8, 'pweight' => 15.8, 'branch' => $this->branch, 'creator' => 0]);
        $this->sync(SourceType::VOUCHER, $this->docs['voucher'] = $main);

        // the stock the entry pages would have left behind (the raw fixtures above do not move it)
        DB::table('tbl_item_nonbarcode')->insert([
            ['item_id' => $bar, 'rem_qty' => 1, 'rem_gweight' => 225.8, 'rem_pweight' => 225.8, 'unitmaking' => 0, 'branch' => $this->branch],
            ['item_id' => $chain, 'rem_qty' => 1, 'rem_gweight' => 50, 'rem_pweight' => 45.8, 'unitmaking' => 3, 'branch' => $this->branch],
        ]);

        $this->docs['rings'] = [$smallRing, $bigRing];
    }

    private function october(array $extra = []): LedgerFilters
    {
        return LedgerFilters::from(['fromdate' => '01/10/2026', 'todate' => '31/10/2026'] + $extra);
    }

    public function test_the_gold_trading_pnl_of_the_scenario(): void
    {
        $this->scenario();
        $report = app(GoldTradingPnlService::class)->summary($this->october());
        $byKind = collect($report['statement'])->keyBy('kind');

        $this->assertSame('165.000', Dec::str($byKind[EventKind::FIX_SALE]['qty'], 3));
        $this->assertMoney(19875, $byKind[EventKind::FIX_SALE]['revenue']);
        $this->assertMoney(16325, $byKind[EventKind::FIX_SALE]['cost']);
        $this->assertMoney(3550, $byKind[EventKind::FIX_SALE]['realized']);

        $this->assertMoney(3660, $byKind[EventKind::SELL_FIXING]['revenue']);
        $this->assertMoney(3150, $byKind[EventKind::SELL_FIXING]['cost']);
        $this->assertMoney(510, $byKind[EventKind::SELL_FIXING]['realized']);

        $this->assertSame('-10.000', Dec::str($byKind[EventKind::SALES_RETURN]['qty'], 3));
        $this->assertMoney(-1200, $byKind[EventKind::SALES_RETURN]['revenue']);
        $this->assertMoney(-983.33, $byKind[EventKind::SALES_RETURN]['cost']);
        $this->assertMoney(-216.67, $byKind[EventKind::SALES_RETURN]['realized']);

        $this->assertSame('185.000', Dec::str($report['totals']['qty'], 3));
        $this->assertMoney(22335, $report['totals']['revenue']);
        $this->assertMoney(18491.67, $report['totals']['cost']);
        $this->assertMoney(3843.33, $report['totals']['realized']);
        $this->assertTrue($report['totals']['uncovered']->isZero());

        // the FIFO trail of each disposal
        $lines = collect($report['lines'])->keyBy(fn ($l) => $l['source_type'].$l['source_id']);
        $trail = fn (string $key) => array_map(fn ($a) => [$a['reference'], Dec::str($a['qty'], 3), Dec::str($a['unit_cost'], 2), Dec::str($a['cost'], 2)],
            app(GoldTradingPnlService::class)->allocations($lines[$key]['id']));

        $this->assertSame([['Opening #'.$this->docs['opening'], '50.000', '95.00', '4750.00'], ['Bill #'.$this->docs['bill1'], '100.000', '100.00', '10000.00']], $trail(SourceType::INVOICE.$this->docs['invA']));
        $this->assertSame([['Bill #'.$this->docs['bill2'], '15.000', '105.00', '1575.00']], $trail(SourceType::INVOICE.$this->docs['invB']));
        $this->assertSame([['Bill #'.$this->docs['bill2'], '30.000', '105.00', '3150.00']], $trail(SourceType::FIXING.$this->docs['sell']));
        $this->assertMoney(125, $lines[SourceType::INVOICE.$this->docs['invB']]['unit_price']);
        $this->assertMoney(122, $lines[SourceType::FIXING.$this->docs['sell']]['unit_price']);
    }

    public function test_the_making_pnl_of_the_scenario(): void
    {
        $this->scenario();
        $report = app(MakingPnlService::class)->summary($this->october());
        $sales = collect($report['statement'])->firstWhere('kind', EventKind::MAKING_SALE);

        $this->assertSame('220.000', Dec::str($sales['gross'], 3));
        $this->assertMoney(390, $sales['revenue']);
        $this->assertMoney(230, $sales['cost']);
        $this->assertMoney(160, $sales['realized']);
        $this->assertMoney(160, $report['totals']['realized']);

        $lines = collect($report['lines'])->where('kind', EventKind::MAKING_SALE)->keyBy('source_id');
        $this->assertMoney(7, $lines[$this->docs['invB']]['per_gross']);
        $this->assertMoney(80, $lines[$this->docs['invB']]['cost']);
        $this->assertMoney(60, $lines[$this->docs['invB']]['realized']);
        $this->assertMoney(5, $lines[$this->docs['invC']]['per_gross']);
        $this->assertMoney(150, $lines[$this->docs['invC']]['cost']);
        $this->assertMoney(100, $lines[$this->docs['invC']]['realized']);
        $this->assertMoney(0, $lines[$this->docs['invA']]['realized']);
    }

    public function test_the_valuation_obligations_summary_and_verification_of_the_scenario(): void
    {
        $this->scenario();

        $valuation = app(InventoryValuationService::class)->summary(LedgerFilters::from([]), 130);
        $this->assertSame('247.500', Dec::str($valuation['totals']['qty'], 3));
        $this->assertMoney(26588.33, $valuation['totals']['cost']);
        $this->assertMoney(107.43, $valuation['totals']['average']);
        $this->assertMoney(32175, $valuation['totals']['market']);
        $this->assertMoney(5586.67, $valuation['totals']['unrealized']);
        $this->assertCount(6, $valuation['layers']);
        $this->assertSame(1, $valuation['physical']['pieces']);
        $this->assertSame('285.800', Dec::str($valuation['physical']['gross'], 3));
        $this->assertSame('279.100', Dec::str($valuation['physical']['pure'], 3));
        $this->assertMoney(190, $valuation['making']['cost']);
        $this->assertSame('0.000', Dec::str($valuation['obligations']['receivable'], 3));
        $this->assertSame('31.600', Dec::str($valuation['obligations']['payable'], 3));

        $obligations = app(ObligationService::class)->summary($this->october());
        $rows = collect($obligations['rows'])->keyBy('party');
        $this->assertSame('-31.600', Dec::str($rows[$this->supplier]['balance'], 3));
        $this->assertFalse($rows->has($this->wholesale), 'settled in full: not listed');

        // before the metal receipt (to-date 21/10) the wholesale customer still owed 15.8 g
        $before = collect(app(ObligationService::class)->summary(LedgerFilters::from(['todate' => '21/10/2026']))['rows'])->keyBy('party');
        $this->assertSame('15.800', Dec::str($before[$this->wholesale]['balance'], 3));

        $summary = app(GoldBusinessSummaryService::class)->summary($this->october(), 130);
        $this->assertMoney(3843.33, $summary['gold']['totals']['realized']);
        $this->assertMoney(160, $summary['making']['totals']['realized']);
        $this->assertMoney(5586.67, $summary['valuation']['unrealized']);

        $gold = collect(app(VerifyService::class)->metalReconciliation())->firstWhere('metal', 'Gold');
        $this->assertSame('279.100', Dec::str($gold['physical'], 3));
        $this->assertSame('247.500', Dec::str($gold['priced'], 3));
        $this->assertSame('-31.600', Dec::str($gold['obligations'], 3));
        $this->assertSame('0.000', Dec::str($gold['unexplained'], 3));
    }

    public function test_the_ring_revaluation_does_not_touch_the_making_pnl(): void
    {
        $this->scenario();
        [$smallRing] = $this->docs['rings'];

        $draft = MetalRevaluationWriter::saveDraft(['reference' => 'SC-REVAL', 'date' => '2026-10-23', 'branch' => $this->branch, 'description' => 'scenario'], [$smallRing => ['new_unitmaking' => '6']], [], 1);
        MetalRevaluationWriter::post($draft['id'], 1);

        $this->assertSame(6.0, (float) DB::table('tbl_item_barcode')->where('id', $smallRing)->value('unitmaking'));
        $this->assertMoney(40, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->where('barcode_id', $smallRing)->where('status', Ledger::ACTIVE)->value('remaining_cost'));
        $this->assertMoney(190, app(InventoryValuationService::class)->summary(LedgerFilters::from([]), 130)['making']['cost']);
        $this->assertMoney(160, app(MakingPnlService::class)->summary($this->october(), false)['totals']['realized']);
        $this->assertMoney(3843.33, app(GoldTradingPnlService::class)->summary($this->october(), false)['totals']['realized']);
    }

    public function test_the_controls_once_the_ledger_is_live(): void
    {
        $this->scenario();
        $this->goLive();

        // a Fix sale of more priced gold than the 247.5 g on hand is refused
        try {
            $this->as($this->retail);
            $this->sync(SourceType::INVOICE, $this->invoice('2026-10-25', [[$this->docs['items']['bar'], 300, 300, 39000, 0]]));
            $this->fail('the sale should have been refused');
        } catch (\App\Support\GoldLedger\LedgerRefusedException $e) {
            $this->assertStringContainsString('needs 300.000 g of priced gold', $e->getMessage());
            $this->assertStringContainsString('only 247.500 g', $e->getMessage());
        }

        // deleting bill 1, whose gold invoice A sold, is refused
        DB::table('tbl_bill_details')->where('bill_id', $this->docs['bill1'])->delete();
        DB::table('tbl_bill')->where('id', $this->docs['bill1'])->delete();
        try {
            $this->sync(SourceType::BILL, $this->docs['bill1']);
            $this->fail('the delete should have been refused');
        } catch (\App\Support\GoldLedger\LedgerRefusedException $e) {
            $this->assertStringContainsString('Invoice #'.$this->docs['invA'], $e->getMessage());
        }
    }
}
