<?php

namespace Tests\Feature\GoldLedger;

use App\Services\GoldLedger\RebuildService;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerRefusedException;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * Every document type, written as raw rows, mapped and posted by GoldLedger::sync():
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger
 */
class LedgerMappingTest extends GoldLedgerTestCase
{
    // ------------------------------------------------------------------ gold trading

    /** The spec example through real documents: 3 Fix bills, a Fix invoice of 150 g pure at 120. */
    public function test_fix_documents_post_fifo_gold_trading(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        foreach ([['2026-01-01', 100, 100], ['2026-01-02', 200, 105], ['2026-01-03', 100, 110]] as [$date, $grams, $rate]) {
            $this->sync(SourceType::BILL, $this->bill($date, [[$bar, $grams, $grams, $grams * $rate, 0]]));
        }

        $invoice = $this->invoice('2026-01-04', [[$bar, 150, 150, 150 * 120, 0]]);
        $this->sync(SourceType::INVOICE, $invoice);

        $sale = $this->events(EventKind::FIX_SALE)[0];
        $this->assertMoney(18000, $sale->revenue);
        $this->assertMoney(15250, $sale->cost);
        $this->assertMoney(2750, $sale->realized);
        $this->assertMoney(120, $sale->unit_price);

        $layers = DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->where('status', Ledger::ACTIVE)->orderBy('layer_date')->get();
        $this->assertSame(['0.000', '150.000', '100.000'], $layers->map(fn ($l) => Dec::str($l->remaining_qty, 3))->all());
        $this->assertMoney(15750, $layers[1]->remaining_cost);
        $this->assertMoney(105, $layers[1]->unit_cost);
    }

    public function test_an_unfix_invoice_is_an_obligation_and_only_its_making_is_earned(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$chain, 100, 91.6, 0, 300]], fix: false));
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-02', [[$chain, 50, 45.8, 0, 250]], fix: false));

        $this->assertSame([], $this->events(EventKind::FIX_SALE));
        $this->assertSame(0, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->count());
        // supplier: −91.6, customer: +45.8 (same test party here)
        $this->assertSame('-45.800', $this->obligationBalance($this->party));

        $making = $this->events(EventKind::MAKING_SALE)[0];
        $this->assertMoney(250, $making->revenue);
        $this->assertMoney(150, $making->cost);     // 50 g of the 100 g bought at 3 / g
        $this->assertMoney(100, $making->realized);
    }

    public function test_a_hedged_fix_invoice_is_netted_to_an_obligation(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$chain, 100, 91.6, 9160, 0]]));

        $invoice = $this->invoice('2026-01-02', [[$chain, 50, 45.8, 4800, 200]], hedge: 1);
        $this->fixing('2026-01-02', 0, 45.8, 4800, invoiceId: $invoice);
        $this->sync(SourceType::INVOICE, $invoice);

        $this->assertSame([], $this->events(EventKind::FIX_SALE), 'a hedged sale realises no gold');
        $this->assertSame('45.800', $this->obligationBalance($this->party));
        $this->assertCount(1, $this->events(EventKind::MAKING_SALE));
    }

    public function test_a_hedge_fixing_synced_on_its_own_posts_its_invoice(): void
    {
        $chain = $this->item();
        $invoice = $this->invoice('2026-01-02', [[$chain, 50, 45.8, 4800, 200]], hedge: 1);
        $fixing = $this->fixing('2026-01-02', 0, 45.8, 4800, invoiceId: $invoice);

        $this->sync(SourceType::FIXING, $fixing);

        $this->assertNotNull(DB::table('tbl_ledger_document')->where('source_type', SourceType::INVOICE)->where('source_id', $invoice)->value('current_posting_id'));
    }

    public function test_fixings_price_and_settle_unfix_weight(): void
    {
        // the customer took 100 g pure Unfix; the company buys 100 g priced, then the customer fixes 60 g
        $chain = $this->item();
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-01', [[$chain, 109.17, 100, 0, 0]], fix: false));
        $this->sync(SourceType::FIXING, $this->fixing('2026-01-02', 0, 100, 10000));
        $this->sync(SourceType::FIXING, $sell = $this->fixing('2026-01-05', 1, 60, 6600));

        $event = $this->events(EventKind::SELL_FIXING)[0];
        $this->assertMoney(6600, $event->revenue);
        $this->assertMoney(6000, $event->cost);
        $this->assertMoney(600, $event->realized);

        // +100 unfix sale, +100 buy fixing, −60 sell fixing
        $this->assertSame('140.000', $this->obligationBalance($this->party));
        $matches = DB::table('tbl_ledger_obligation_match')->where('party', $this->party)->get();
        $this->assertCount(1, $matches);
        $this->assertSame('60.000', Dec::str($matches[0]->qty, 3));
        $this->assertSame((int) DB::table('tbl_ledger_obligation')->where('source_id', $sell)->where('source_type', SourceType::FIXING)->value('id'), (int) $matches[0]->settle_id);
    }

    public function test_a_sales_return_restores_the_cost_of_its_sale_and_follows_an_edit_of_it(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $this->bill('2026-01-02', [[$bar, 100, 100, 11000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-03', [[$bar, 150, 150, 18000, 0]]));
        $this->sync(SourceType::SALES_RETURN, $return = $this->salesReturn('2026-01-10', [[$bar, 30, 30, 3600, 0]], $invoice));

        // the sale cost 10,000 + 5,500 = 15,500 for 150 g: 30 g = 3,100
        $event = $this->events(EventKind::SALES_RETURN)[0];
        $this->assertMoney(-3600, $event->revenue);
        $this->assertMoney(-3100, $event->cost);
        $this->assertMoney(-500, $event->realized);

        // the invoice is deleted: the return can no longer be traced and re-enters at its refund
        DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->delete();
        DB::table('tbl_invoice')->where('id', $invoice)->delete();
        $this->sync(SourceType::INVOICE, $invoice);

        $event = $this->events(EventKind::SALES_RETURN, SourceType::SALES_RETURN, $return)[0];
        $this->assertMoney(-3600, $event->cost);
        $this->assertMoney(0, $event->realized);
        // both the gold and the making of the line could no longer be traced
        $this->assertSame(2, DB::table('tbl_ledger_exception')->where('kind', ExceptionKind::UNLINKED_RETURN)->where('status', Ledger::ACTIVE)->count());
    }

    public function test_a_fix_purchase_return_takes_back_its_own_bill_first(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::BILL, $second = $this->bill('2026-01-02', [[$bar, 100, 100, 11000, 0]]));

        $this->sync(SourceType::PURCHASE_RETURN, $this->purchaseReturn('2026-01-05', [[$bar, 40, 40, 4400, 0]], $second));

        $event = $this->events(EventKind::FIX_PURCHASE_RETURN)[0];
        $this->assertMoney(4400, $event->cost, 'the 110 / g layer of the returned bill, not the older 100 / g one');
        $this->assertMoney(0, $event->realized);
    }

    public function test_an_opening_is_costed_at_its_own_rate_or_the_book_rate(): void
    {
        // the book rate falls back to the navbar rate when no document carries one (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['metal_rate' => 400]);

        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::OPENING, $this->opening('2026-01-01', [[$bar, 10, 10, 0]], 95.5));
        $this->sync(SourceType::OPENING, $this->opening('2026-01-01', [[$bar, 10, 10, 0]]));

        $layers = DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->orderBy('id')->get();
        $this->assertSame(Ledger::BASIS_OPENING_RATE, (int) $layers[0]->cost_basis);
        $this->assertMoney(955, $layers[0]->cost);
        $this->assertSame(Ledger::BASIS_BOOK_RATE, (int) $layers[1]->cost_basis);
        $this->assertTrue(Dec::amount($layers[1]->cost)->isPositive());
    }

    public function test_an_unclassified_item_is_left_out_of_the_priced_pools_and_reported(): void
    {
        $odd = $this->item(2, ItemMetal::UNCLASSIFIED);
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$odd, 10, 9, 900, 0]]));

        $this->assertSame(0, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->count());
        $this->assertSame(1, DB::table('tbl_ledger_exception')->where('kind', ExceptionKind::UNCLASSIFIED_METAL)->count());
    }

    public function test_items_without_a_metal_are_classified_and_set_ones_are_left_alone(): void
    {
        $imported = $this->item(2, ItemMetal::UNCLASSIFIED, 0.916, '22');      // e.g. from ej:import-backup
        $chosen = $this->item(2, ItemMetal::SILVER, 0.916, '22');             // set by hand: kept
        $unknown = $this->item(2, ItemMetal::UNCLASSIFIED, 0.5, 'misc');

        $dry = (new \App\Services\GoldLedger\ItemClassifier)->classify(false);
        $this->assertSame(ItemMetal::UNCLASSIFIED, (int) DB::table('tbl_item')->where('id', $imported)->value('metal'), 'a dry run writes nothing');
        $this->assertGreaterThanOrEqual(1, $dry['classified']['Gold'] ?? 0);

        $result = (new \App\Services\GoldLedger\ItemClassifier)->classify();
        $this->assertSame(ItemMetal::GOLD, (int) DB::table('tbl_item')->where('id', $imported)->value('metal'));
        $this->assertSame(ItemMetal::SILVER, (int) DB::table('tbl_item')->where('id', $chosen)->value('metal'));
        $this->assertSame(ItemMetal::UNCLASSIFIED, (int) DB::table('tbl_item')->where('id', $unknown)->value('metal'));
        $this->assertContains(DB::table('tbl_item')->where('id', $unknown)->value('item_code'), $result['unclassified']);
    }

    // ------------------------------------------------------------------ making

    public function test_barcode_pieces_carry_their_share_of_the_bill_making(): void
    {
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $bill = $this->bill('2026-01-01', [[$ring, 30, 22.5, 2250, 90, [10, 20]]]);
        $this->sync(SourceType::BILL, $bill);
        [$small, $large] = $this->piecesOf($bill);

        $layers = DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->orderBy('id')->get();
        $this->assertSame([$this->pieceBarcode($small), $this->pieceBarcode($large)], $layers->pluck('barcode')->all());
        $this->assertMoney(30, $layers[0]->cost);
        $this->assertMoney(60, $layers[1]->cost);

        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-05', [[$ring, 20, 15, 1650, 150, $large]]));
        $making = $this->events(EventKind::MAKING_SALE)[0];
        $this->assertSame($this->pieceBarcode($large), $making->barcode);
        $this->assertMoney(60, $making->cost);
        $this->assertMoney(90, $making->realized);
    }

    public function test_a_returned_piece_gets_the_making_cost_of_its_sale(): void
    {
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $bill = $this->bill('2026-01-01', [[$ring, 20, 15, 1500, 80, [20]]]);
        $this->sync(SourceType::BILL, $bill);
        $invoice = $this->invoice('2026-01-05', [[$ring, 20, 15, 1650, 150, $this->piecesOf($bill)[0]]]);
        $this->sync(SourceType::INVOICE, $invoice);

        $this->sync(SourceType::SALES_RETURN, $this->salesReturn('2026-01-08', [[$ring, 20, 15, 1650, 150, [20]]], $invoice));

        $event = $this->events(EventKind::MAKING_SALES_RETURN)[0];
        $this->assertMoney(-150, $event->revenue);
        $this->assertMoney(-80, $event->cost);
        // the new piece of the return holds the original making cost again
        $this->assertMoney(80, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->where('cost_basis', Ledger::BASIS_RESTORED)->value('remaining_cost'));
    }

    public function test_purchased_jewellery_and_its_gold_are_two_separate_results(): void
    {
        $ring = $this->item(1, ItemMetal::GOLD, 0.75, '18');
        $bill = $this->bill('2026-01-01', [[$ring, 100, 75, 7500, 300, [100]]]);
        $this->sync(SourceType::BILL, $bill);
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-02', [[$ring, 100, 75, 7875, 500, $this->piecesOf($bill)[0]]]));

        $this->assertMoney(375, $this->events(EventKind::FIX_SALE)[0]->realized);
        $this->assertMoney(200, $this->events(EventKind::MAKING_SALE)[0]->realized);
    }

    public function test_an_exchange_carries_making_and_prices_nothing(): void
    {
        $scrap = $this->item();
        $chain = $this->item();
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$scrap, 50, 45.8, 4580, 100]]));

        $exchange = (int) DB::table('tbl_exchange_metal')->insertGetId(['date' => '2026-01-03', 'memo' => '', 'party' => 0, 'branch' => $this->branch, 'creator' => 0]);
        foreach ([[$scrap, 1, 50, 45.8, 0], [$chain, 2, 48, 43.97, 60]] as [$item, $type, $g, $p, $m]) {
            DB::table('tbl_exchange_metal_details')->insert([
                'exchange_metal_id' => $exchange, 'item_id' => $item, 'item_details_id' => 0, 'description' => '', 'purity' => $p / $g,
                'quantity' => 1, 'gweight' => $g, 'pweight' => $p, 'unitmaking' => 0, 'totalmaking' => $m, 'branch' => $this->branch, 'type' => $type,
            ]);
        }
        $this->sync(SourceType::EXCHANGE, $exchange);

        $this->assertMoney(100, DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_MAKING)->where('cost_basis', Ledger::BASIS_CARRIED)->value('cost'));
        $this->assertMoney(0, $this->events(EventKind::MAKING_EXCHANGE_OUT)[0]->realized);
        $this->assertSame('45.800', Dec::str(DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->sum('remaining_qty'), 3));
    }

    // ------------------------------------------------------------------ edits, refusals, rebuild

    public function test_an_edited_invoice_is_reversed_and_reposted_once(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 100, 100, 10000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-02', [[$bar, 40, 40, 4400, 0]]));

        // the legacy edit: lines deleted and re-inserted with new ids
        DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->delete();
        $this->invoiceLines($invoice, [[$bar, 60, 60, 6600, 0]]);
        $this->sync(SourceType::INVOICE, $invoice);
        $this->sync(SourceType::INVOICE, $invoice); // unchanged: no-op

        $events = $this->events(EventKind::FIX_SALE);
        $this->assertCount(1, $events);
        $this->assertMoney(6000, $events[0]->cost);

        $postings = DB::table('tbl_ledger_posting')->join('tbl_ledger_document as d', 'd.id', '=', 'tbl_ledger_posting.document_id')
            ->where('d.source_type', SourceType::INVOICE)->where('d.source_id', $invoice)->orderBy('tbl_ledger_posting.id')->pluck('kind')->all();
        $this->assertSame([Ledger::POST, Ledger::REVERSE, Ledger::POST], array_map('intval', $postings));
        $this->assertSame('40.000', Dec::str(DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->sum('remaining_qty'), 3));
    }

    public function test_a_live_ledger_refuses_a_short_fix_sale_and_soft_mode_records_it(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));

        $soft = $this->invoice('2026-01-02', [[$bar, 15, 15, 1650, 0]]);
        $this->sync(SourceType::INVOICE, $soft);
        $this->assertSame(1, DB::table('tbl_ledger_exception')->where('kind', ExceptionKind::UNCOVERED_GOLD)->count());

        $this->goLive();
        $this->expectException(LedgerRefusedException::class);
        $this->sync(SourceType::INVOICE, $this->invoice('2026-01-03', [[$bar, 1, 1, 110, 0]]));
    }

    public function test_a_live_ledger_refuses_deleting_a_bill_whose_gold_was_sold(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $bill = $this->bill('2026-01-01', [[$bar, 10, 10, 1000, 0]]));
        $this->sync(SourceType::INVOICE, $invoice = $this->invoice('2026-01-02', [[$bar, 5, 5, 600, 0]]));
        $this->goLive();

        DB::table('tbl_bill_details')->where('bill_id', $bill)->delete();
        DB::table('tbl_bill')->where('id', $bill)->delete();

        try {
            $this->sync(SourceType::BILL, $bill);
            $this->fail('the delete should have been refused');
        } catch (LedgerRefusedException $e) {
            $this->assertStringContainsString('Invoice #'.$invoice, $e->getMessage());
        }
    }

    public function test_the_rebuild_replays_every_document_into_the_same_result(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $mine = [
            [SourceType::BILL, $this->bill('2026-02-01', [[$bar, 100, 100, 10000, 0]])],
            [SourceType::INVOICE, $this->invoice('2026-02-03', [[$bar, 30, 30, 3600, 0]])],
            // a buy fixing on the sale day goes before the sale, a sell fixing after it
            [SourceType::FIXING, $sell = $this->fixing('2026-02-03', 1, 10, 1250)],
            [SourceType::FIXING, $buy = $this->fixing('2026-02-03', 0, 5, 525)],
        ];

        $order = array_values(array_filter((new RebuildService)->documents(), fn ($d) => in_array($d, $mine, true)));
        $this->assertSame([$mine[0], [SourceType::FIXING, $buy], $mine[1], [SourceType::FIXING, $sell]], $order);
    }
}
