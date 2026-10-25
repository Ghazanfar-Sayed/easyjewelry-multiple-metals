<?php

namespace Tests\Feature\GoldLedger;

use App\Services\GoldLedger\Reports\GoldBusinessSummaryService;
use App\Services\GoldLedger\Reports\GoldTradingPnlService;
use App\Services\GoldLedger\Reports\InventoryValuationService;
use App\Services\GoldLedger\Reports\LedgerFilters;
use App\Services\GoldLedger\Reports\MakingPnlService;
use App\Services\GoldLedger\Reports\ObligationService;
use App\Services\MetalRates;
use App\Services\MetalRevaluationWriter;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * The report services of the gold ledger, and the isolation of the unrealized side (valuation,
 * the existing making revaluation) from every realized figure:
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger
 */
class LedgerReportsTest extends GoldLedgerTestCase
{
    private function filters(array $extra = []): LedgerFilters
    {
        return LedgerFilters::from(['fromdate' => '2026-01-01', 'todate' => '2026-12-31'] + $extra);
    }

    /** 100 g pure at 100 and 200 g at 105, then 150 g sold at 120. */
    private function trade(): array
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $this->bill('2026-01-02', [[$bar, 200, 200, 21000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-04', [[$bar, 150, 150, 18000, 0]]));

        return [$bar, $invoice];
    }

    public function test_the_gold_trading_statement_and_its_fifo_trail(): void
    {
        [, $invoice] = $this->trade();
        $report = app(GoldTradingPnlService::class)->summary($this->filters());

        $sales = $report['statement'][0];
        $this->assertSame(EventKind::FIX_SALE, $sales['kind']);
        $this->assertMoney(18000, $sales['revenue']);
        $this->assertMoney(15250, $sales['cost']);
        $this->assertMoney(2750, $report['totals']['realized']);

        $line = $report['lines'][0];
        $this->assertSame('Invoice #'.$invoice, $line['reference']);
        $this->assertMoney(120, $line['unit_price']);

        $trail = app(GoldTradingPnlService::class)->allocations($line['id']);
        $this->assertCount(2, $trail);
        $this->assertSame(['100.000', '50.000'], array_map(fn ($a) => Dec::str($a['qty'], 3), $trail));
        $this->assertSame(['100.00', '105.00'], array_map(fn ($a) => Dec::str($a['unit_cost'], 2), $trail));
    }

    public function test_a_rising_gold_price_is_unrealized_and_never_in_the_realized_result(): void
    {
        $this->trade();
        $valuation = app(InventoryValuationService::class);

        // 150 g left at 105 = 15,750; at 110 the stock is worth 16,500
        $up = $valuation->summary($this->filters(), 110);
        $this->assertMoney(15750, $up['totals']['cost']);
        $this->assertMoney(16500, $up['totals']['market']);
        $this->assertMoney(750, $up['totals']['unrealized']);

        $down = $valuation->summary($this->filters(), 100);
        $this->assertMoney(-750, $down['totals']['unrealized']);

        // taking a snapshot stores the moment and changes no cost layer and no realized figure
        $before = DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray();
        $valuation->snapshot($this->filters(), 110, 'test', 1);
        $this->assertEquals($before, DB::table('tbl_ledger_layer')->orderBy('id')->get(['remaining_qty', 'remaining_cost'])->toArray());
        $this->assertSame(1, DB::table('tbl_ledger_valuation_snapshot')->count());
        $this->assertMoney(2750, app(GoldTradingPnlService::class)->summary($this->filters(), false)['totals']['realized']);
    }

    public function test_a_metal_without_a_rate_cannot_be_snapshotted(): void
    {
        $silver = $this->item(2, ItemMetal::SILVER, 0.999, '999');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$silver, 1000, 999, 2997, 0]]));

        $filters = $this->filters(['metal' => ItemMetal::SILVER]);
        $summary = app(InventoryValuationService::class)->summary($filters);
        $this->assertTrue($summary['rate_missing']);
        $this->assertMoney(2997, $summary['totals']['cost']);

        try {
            app(InventoryValuationService::class)->snapshot($filters, null, 'no rate', 1);
            $this->fail('a snapshot without a rate must be refused');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, DB::table('tbl_ledger_valuation_snapshot')->count());
        }

        // with a typed rate it is stored, as a silver snapshot the gold summary never shows
        app(InventoryValuationService::class)->snapshot($filters, 3.5, 'silver', 1);
        $this->assertSame(ItemMetal::SILVER, (int) DB::table('tbl_ledger_valuation_snapshot')->value('metal'));
        $this->assertNull(app(GoldBusinessSummaryService::class)->summary($this->filters(), 110)['valuation']['snapshot']);
    }

    public function test_selling_after_a_price_rise_realises_only_the_fifo_result(): void
    {
        [$bar] = $this->trade();
        app(InventoryValuationService::class)->snapshot($this->filters(), 130, 'before the sale', 1);

        // the remaining 150 g (at 105) sold at 130: realised 150 × 25, nothing of the snapshot added
        $this->sync(SourceType::INVOICE, $this->invoice('2026-02-01', [[$bar, 150, 150, 19500, 0]]));
        $this->assertMoney(2750 + 3750, app(GoldTradingPnlService::class)->summary($this->filters(), false)['totals']['realized']);
    }

    public function test_the_making_statement_is_separate_from_gold(): void
    {
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $bill = $this->bill('2026-01-01', [[$ring, 100, 75, 7500, 300, [100]]]);
        $this->sync(SourceType::BILL, $bill);
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-02', [[$ring, 100, 75, 7875, 500, $this->piecesOf($bill)[0]]]));

        $making = app(MakingPnlService::class)->summary($this->filters());
        $this->assertMoney(500, $making['totals']['revenue']);
        $this->assertMoney(300, $making['totals']['cost']);
        $this->assertMoney(200, $making['totals']['realized']);
        $this->assertMoney(5, $making['lines'][0]['per_gross']);

        $gold = app(GoldTradingPnlService::class)->summary($this->filters(), false);
        $this->assertMoney(375, $gold['totals']['realized']);

        // the summary shows the blocks side by side and never one combined profit
        $summary = app(GoldBusinessSummaryService::class)->summary($this->filters(), 110);
        $this->assertMoney(375, $summary['gold']['totals']['realized']);
        $this->assertMoney(200, $summary['making']['totals']['realized']);
        $this->assertArrayNotHasKey('total', $summary);
        $this->assertArrayNotHasKey('net_profit', $summary);
    }

    public function test_a_making_revaluation_changes_stock_but_not_the_recorded_making_cost(): void
    {
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $bill = $this->bill('2026-01-01', [[$ring, 10, 7.5, 750, 80, [10]]]);
        $this->sync(SourceType::BILL, $bill);
        $piece = $this->piecesOf($bill)[0];
        $journals = DB::table('tbl_journal')->count();

        // the existing workflow re-states the piece's making rate from 8 / g to 20 / g
        $draft = MetalRevaluationWriter::saveDraft(['reference' => 'RV-LEDGER', 'date' => '2026-01-03', 'branch' => $this->branch, 'description' => 'test'], [$piece => ['new_unitmaking' => '20']], [], 1);
        $result = MetalRevaluationWriter::post($draft['id'], 1);
        $this->assertSame('posted', $result['status']);
        $this->assertSame(20.0, (float) DB::table('tbl_item_barcode')->where('id', $piece)->value('unitmaking'));

        // its before / after snapshot is still there, and no journal was written
        $line = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $draft['id'])->first();
        $this->assertSame(8.0, (float) $line->old_unitmaking);
        $this->assertSame(20.0, (float) $line->new_unitmaking);
        $this->assertSame($journals, DB::table('tbl_journal')->count());

        // the ledger still holds the making the company paid, and a sale realises against it
        $this->assertMoney(80, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->where('barcode', $this->pieceBarcode($piece))->value('cost'));
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-05', [[$ring, 10, 7.5, 825, 150, $piece]]));
        $this->assertMoney(70, $this->events(EventKind::MAKING_SALE)[0]->realized);
    }

    public function test_a_non_barcode_making_revaluation_leaves_the_ledger_alone(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$chain, 50, 45.8, 4580, 400]]));
        DB::table('tbl_item_nonbarcode')->insert(['item_id' => $chain, 'rem_qty' => 1, 'rem_gweight' => 50, 'rem_pweight' => 45.8, 'unitmaking' => 8, 'branch' => $this->branch]);

        $draft = MetalRevaluationWriter::saveDraft(['reference' => 'RV-LEDGER-NB', 'date' => '2026-01-03', 'branch' => $this->branch, 'description' => 'test'], [], [$chain => ['new_unitmaking' => '12']], 1);
        MetalRevaluationWriter::post($draft['id'], 1);

        $this->assertMoney(400, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->where('item_id', $chain)->value('remaining_cost'));
    }

    public function test_obligations_show_who_owes_metal_and_since_when(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-01', [[$chain, 109.17, 100, 0, 0]], fix: false));
        $this->sync(SourceType::FIXING, $this->fixing('2026-01-05', 1, 30, 3300));

        $report = app(ObligationService::class)->summary($this->filters());
        $row = collect($report['rows'])->firstWhere('party', $this->party);
        $this->assertSame('70.000', Dec::str($row['balance'], 3));
        $this->assertSame('2026-01-01', $row['open_since']);

        $movements = app(ObligationService::class)->movements($this->party, ItemMetal::GOLD);
        $this->assertSame(['70.000', '0.000'], array_map(fn ($m) => Dec::str($m['open'], 3), $movements));
    }

    public function test_a_rate_change_is_kept_in_the_rate_history(): void
    {
        $before = DB::table('tbl_metal_rate_history')->count();
        $current = (float) DB::table('tbl_metal_rate')->where('karat', '22')->value('rate');

        MetalRates::set('22', $current + 1.25, 1);
        MetalRates::set('22', $current + 1.25, 1); // unchanged: no second row

        $this->assertSame($before + 1, DB::table('tbl_metal_rate_history')->count());
        $row = DB::table('tbl_metal_rate_history')->orderByDesc('id')->first();
        $this->assertSame('manual', $row->source);
        $this->assertEqualsWithDelta($current, (float) $row->previous_rate, 1e-6);
    }
}
