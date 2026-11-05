<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\StockLedger;
use App\Models\User;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * App\Services\StockLedgerService and the two pages on top of it (classic /stockledger,
 * Filament Reports\StockLedger).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back
 * (phpunit.xml pins sqlite :memory:, so it must be bypassed):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StockLedgerTest.php
 */
class StockLedgerTest extends TestCase
{
    protected User $admin;

    protected int $party = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        $this->party = (int) DB::table('tbl_party')->min('id');
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    protected function item(int $barcodeable): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22',
            'item_code' => 'SLTEST'.uniqid(),
            'description' => 'Stock ledger test item',
            'standard_purity' => 0.9,
            'actual_purity' => 0.9,
            'barcodeable' => $barcodeable,
            'taxable' => 1,
        ]);
    }

    /** tbl_bill / tbl_invoice ids are not auto-increment (the legacy numbers them itself). */
    protected function insertNumbered(string $table, array $row): int
    {
        $id = (int) DB::table($table)->max('id') + 1;
        DB::table($table)->insert(['id' => $id] + $row);

        return $id;
    }

    /** A Fix bill (priced metal, billtype 2) with one line; returns [bill id, line id]. */
    protected function bill(int $itemId, string $date, array $line, int $branch = 1, int $billtype = 2, float $rate = 2400): array
    {
        $bill = $this->insertNumbered('tbl_bill', [
            'billtype' => $billtype, 'billrefnumber' => 'SL-BILL-'.uniqid(), 'metalozrate' => $rate, 'exchangerate' => 1,
            'date' => $date, 'party' => $this->party, 'currency' => 1, 'branch' => $branch, 'creator' => $this->admin->userid,
        ]);
        $lineId = (int) DB::table('tbl_bill_details')->insertGetId(array_merge([
            'bill_id' => $bill, 'item_id' => $itemId, 'description' => 'Ring', 'purity' => 0.9, 'branch' => $branch,
        ], $line));

        return [$bill, $lineId];
    }

    protected function piece(int $itemId, string $code, array $overrides): int
    {
        return (int) DB::table('tbl_item_barcode')->insertGetId(array_merge([
            'in_type' => 1, 'in_ref_id' => 0, 'in_ref_details_id' => 0,
            'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $itemId, 'barcode' => $code, 'description' => 'Ring', 'purity' => 0.9,
            'gweight' => 10, 'gweighttag' => 10, 'remarks' => '', 'pweight' => 9, 'unitmaking' => 30, 'branch' => 1,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ], $overrides));
    }

    /**
     * One piece bought on a priced bill on 2025-02-05 in branch 1: metal 2,700 for 9 g pure
     * (300 / g) + making 30 x 10 g = 300, so it is worth 3,000.
     *
     * @return array{item: int, code: string, piece: int, bill: int}
     */
    protected function boughtPiece(): array
    {
        $item = $this->item(1);
        $code = 'SL'.random_int(100000, 999999);
        [$bill, $line] = $this->bill($item, '2025-02-05', ['quantity' => 1, 'gweight' => 10, 'pweight' => 9, 'unitmaking' => 30, 'totalmaking' => 300, 'subtotal' => 3000]);
        $piece = $this->piece($item, $code, ['in_ref_id' => $bill, 'in_ref_details_id' => $line]);

        return compact('item', 'code', 'piece', 'bill');
    }

    protected function sell(int $itemId, int $pieceId, string $date, int $branch = 1): int
    {
        $invoice = $this->insertNumbered('tbl_invoice', [
            'invoicetype' => 2, 'invoicerefnumber' => 'SL-INV-'.uniqid(), 'date' => $date, 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'branch' => $branch, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $invoice, 'item_id' => $itemId, 'item_details_id' => $pieceId, 'description' => 'Ring',
            'quantity' => 1, 'gweight' => 10, 'pweight' => 9, 'subtotal' => 4000, 'branch' => $branch,
        ]);
        DB::table('tbl_item_barcode')->where('id', $pieceId)->update(['out_type' => 2, 'out_ref_id' => $invoice, 'available' => 1]);

        return $invoice;
    }

    /** TransferMetal::moveBarcode(): the row goes out (out_type 5), a copy arrives (in_type 5). */
    protected function transfer(int $itemId, int $pieceId, string $date, int $to): int
    {
        $source = DB::table('tbl_item_barcode')->where('id', $pieceId)->first();
        $transfer = (int) DB::table('tbl_transfer_metal')->insertGetId([
            'date' => $date, 'type' => 1, 'item_id' => $itemId, 'item_details_id' => $pieceId,
            'from_branch' => (int) $source->branch, 'to_branch' => $to, 'quantity' => 1,
            'gweight' => $source->gweight, 'pweight' => $source->pweight, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_item_barcode')->where('id', $pieceId)->update(['out_type' => 5, 'out_ref_id' => $transfer, 'out_ref_details_id' => $transfer, 'available' => 1]);

        return $this->piece($itemId, (string) $source->barcode, [
            'in_type' => 5, 'in_ref_id' => $transfer, 'in_ref_details_id' => $transfer, 'branch' => $to,
            'gweight' => $source->gweight, 'pweight' => $source->pweight, 'unitmaking' => $source->unitmaking,
        ]);
    }

    protected function summaryRow(array $summary, string $key): ?array
    {
        foreach ($summary['rows'] as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    protected function summary(?string $from, ?string $to, ?int $branch, int $item): array
    {
        return (new StockLedgerService)->summary($from, $to, $branch, ['item' => $item, 'hide_inactive' => true]);
    }

    protected function assertBucket(array $expected, array $bucket): void
    {
        foreach ($expected as $metric => $value) {
            $this->assertEqualsWithDelta($value, $bucket[$metric], 0.0001, $metric);
        }
    }

    // ------------------------------------------------------------------ barcoded

    public function test_a_piece_is_valued_at_its_own_cost_and_moves_from_opening_to_out(): void
    {
        $p = $this->boughtPiece();
        $this->sell($p['item'], $p['piece'], '2025-03-10');

        $feb = $this->summaryRow($this->summary('2025-02-01', '2025-02-28', null, $p['item']), 'b:'.$p['code']);
        $this->assertBucket(['qty' => 0, 'value' => 0], $feb['opening']);
        $this->assertBucket(['qty' => 1, 'gweight' => 10, 'pweight' => 9, 'value' => 3000], $feb['in']);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $feb['closing']);
        $this->assertFalse($feb['deemed']);

        $mar = $this->summaryRow($this->summary('2025-03-01', '2025-03-31', null, $p['item']), 'b:'.$p['code']);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $mar['opening']);
        $this->assertBucket(['qty' => 1, 'pweight' => 9, 'value' => 3000], $mar['out']);
        $this->assertBucket(['qty' => 0, 'gweight' => 0, 'pweight' => 0, 'value' => 0], $mar['closing']);

        // sold before the period, nothing on hand: hidden; shown when asked for
        $this->assertNull($this->summaryRow($this->summary('2025-04-01', '2025-04-30', null, $p['item']), 'b:'.$p['code']));
        $all = (new StockLedgerService)->summary('2025-04-01', '2025-04-30', null, ['item' => $p['item'], 'hide_inactive' => false]);
        $this->assertNotNull($this->summaryRow($all, 'b:'.$p['code']));
    }

    public function test_a_transfer_is_internal_across_branches_and_an_in_and_out_per_branch(): void
    {
        $p = $this->boughtPiece();
        $copy = $this->transfer($p['item'], $p['piece'], '2025-02-20', 2);

        $key = 'b:'.$p['code'];

        $all = $this->summaryRow($this->summary('2025-02-01', '2025-02-28', null, $p['item']), $key);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $all['in']);
        $this->assertBucket(['qty' => 0], $all['out']);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $all['closing']);

        $one = $this->summaryRow($this->summary('2025-02-01', '2025-02-28', 1, $p['item']), $key);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $one['in']);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $one['out']);
        $this->assertBucket(['qty' => 0, 'value' => 0], $one['closing']);

        $two = $this->summaryRow($this->summary('2025-02-01', '2025-02-28', 2, $p['item']), $key);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $two['in']);
        $this->assertBucket(['qty' => 1, 'value' => 3000], $two['closing']);

        $detail = (new StockLedgerService)->detail(null, $p['code'], '2025-02-01', '2025-02-28', 2);
        $this->assertSame(['transfer_in'], array_column($detail['lines'], 'kind'));
        $this->assertSame($copy, $detail['lines'][0]['piece_id']);
        $this->assertSame('Main Branch → Branch 2', $detail['lines'][0]['party']);
    }

    public function test_a_posted_revaluation_changes_the_weight_and_the_value(): void
    {
        $p = $this->boughtPiece();

        // posted: the row now carries the new weights; a draft changes nothing
        foreach ([[2, 9.5, 8.55, '2025-02-15'], [1, 9.0, 8.1, '2025-02-16']] as [$status, $g, $pw, $date]) {
            $revaluation = (int) DB::table('tbl_metal_revaluation')->insertGetId([
                'reference' => 'RV-SL-'.$status, 'date' => $date, 'branch' => 1, 'status' => $status, 'creator' => $this->admin->userid,
            ]);
            DB::table('tbl_metal_revaluation_details')->insert([
                'revaluation_id' => $revaluation, 'item_id' => $p['item'], 'item_details_id' => $p['piece'], 'barcodeable' => 1,
                'barcode' => $p['code'], 'old_gweight' => $status === 2 ? 10 : 9.5, 'new_gweight' => $g,
                'old_pweight' => $status === 2 ? 9 : 8.55, 'new_pweight' => $pw,
                'old_unitmaking' => 30, 'new_unitmaking' => 30, 'reason' => 'scale', 'branch' => 1,
            ]);
        }
        DB::table('tbl_item_barcode')->where('id', $p['piece'])->update(['gweight' => 9.5, 'pweight' => 8.55]);

        $row = $this->summaryRow($this->summary('2025-02-01', '2025-02-28', null, $p['item']), 'b:'.$p['code']);

        // in at the weight it was bought with; the loss of 0.45 g pure (x 300) and 0.5 g making (x 30) is an Out
        $this->assertBucket(['qty' => 1, 'gweight' => 10, 'pweight' => 9, 'value' => 3000], $row['in']);
        $this->assertBucket(['qty' => 0, 'gweight' => 0.5, 'pweight' => 0.45, 'value' => 150], $row['out']);
        $this->assertBucket(['qty' => 1, 'gweight' => 9.5, 'pweight' => 8.55, 'value' => 2850], $row['closing']);

        $detail = (new StockLedgerService)->detail(null, $p['code'], '2025-02-01', '2025-02-28', null);
        $this->assertSame(['purchase', 'revaluation'], array_column($detail['lines'], 'kind'));
    }

    public function test_a_piece_without_a_priced_bill_is_deemed(): void
    {
        $item = $this->item(1);
        $code = 'SL'.random_int(100000, 999999);
        $opening = (int) DB::table('tbl_opening')->insertGetId(['date' => '2025-01-10', 'branch' => 1, 'creator' => $this->admin->userid]);
        $this->piece($item, $code, ['in_type' => 4, 'in_ref_id' => $opening]);

        $row = $this->summaryRow($this->summary('2025-01-01', '2025-01-31', null, $item), 'b:'.$code);

        $this->assertTrue($row['deemed']);
        $this->assertBucket(['qty' => 1, 'pweight' => 9], $row['in']);
        // making 300 + 9 g at a market rate
        $this->assertGreaterThan(300, $row['in']['value']);
    }

    // ------------------------------------------------------------------ non-barcoded

    public function test_a_non_barcoded_item_is_valued_fifo_and_matches_the_items_list(): void
    {
        $item = $this->item(2);

        // 18 g pure for 5,400: 300 / g
        $this->bill($item, '2025-02-05', ['quantity' => 2, 'gweight' => 20, 'pweight' => 18, 'totalmaking' => 0, 'subtotal' => 5400]);

        $invoice = $this->insertNumbered('tbl_invoice', [
            'invoicetype' => 2, 'invoicerefnumber' => 'SL-INV-NB', 'date' => '2025-03-10', 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'branch' => 1, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $invoice, 'item_id' => $item, 'item_details_id' => $item, 'description' => 'Chain',
            'quantity' => 1, 'gweight' => 5, 'pweight' => 4.5, 'subtotal' => 2000, 'branch' => 1,
        ]);

        DB::table('tbl_transfer_metal')->insert([
            'date' => '2025-03-20', 'type' => 2, 'item_id' => $item, 'item_details_id' => 0, 'from_branch' => 1, 'to_branch' => 2,
            'quantity' => 0, 'gweight' => 5, 'pweight' => 4.5, 'creator' => $this->admin->userid,
        ]);

        $row = $this->summaryRow($this->summary('2025-02-01', '2025-03-31', null, $item), 'i:'.$item);
        $this->assertBucket(['qty' => 2, 'gweight' => 20, 'pweight' => 18, 'value' => 5400], $row['in']);
        $this->assertBucket(['qty' => 1, 'gweight' => 5, 'pweight' => 4.5, 'value' => 1350], $row['out']);
        $this->assertBucket(['qty' => 1, 'gweight' => 15, 'pweight' => 13.5, 'value' => 4050], $row['closing']);

        // branch 2 only holds what was transferred, at the average cost on hand that day
        $two = $this->summaryRow($this->summary('2025-02-01', '2025-03-31', 2, $item), 'i:'.$item);
        $this->assertBucket(['qty' => 0, 'gweight' => 5, 'pweight' => 4.5, 'value' => 1350], $two['in']);

        // the closing of everything ever recorded = fetchavailabilitynonbarcodes()
        foreach ([null, 1, 2] as $branch) {
            $service = new StockLedgerService;
            $check = $service->stockCheck($branch, ['item' => $item]);
            $this->assertSame(1, $check['checked']);
            $this->assertSame([], $check['differences'], 'branch '.var_export($branch, true));

            [$q, $g, $pw] = fetchavailabilitynonbarcodes($item, $branch ?? 'branch');
            $ever = $service->summary(null, null, $branch, ['item' => $item])['rows'][0]['closing'];
            $this->assertBucket(['qty' => $q, 'gweight' => $g, 'pweight' => $pw], $ever);
        }
    }

    public function test_the_stock_check_reports_stock_written_without_a_document(): void
    {
        $p = $this->boughtPiece();

        $this->assertSame([], (new StockLedgerService)->stockCheck(null, ['item' => $p['item']])['differences']);

        // a detail line whose document is gone: the Items list still counts it
        $item = $this->item(2);
        DB::table('tbl_bill_details')->insert([
            'bill_id' => 999999999, 'item_id' => $item, 'description' => 'orphan', 'quantity' => 1, 'gweight' => 3, 'pweight' => 2.7, 'branch' => 1,
        ]);

        $differences = (new StockLedgerService)->stockCheck(null, ['item' => $item])['differences'];
        $this->assertCount(1, $differences);
        $this->assertEqualsWithDelta(3, $differences[0]['stock']['gweight'], 0.0001);
        $this->assertEqualsWithDelta(0, $differences[0]['ledger']['gweight'], 0.0001);
    }

    // ------------------------------------------------------------------ pages

    public function test_the_classic_page_shows_the_summary_and_the_detail(): void
    {
        $p = $this->boughtPiece();

        $this->get('/stockledger?period=all&item='.$p['item'])
            ->assertOk()
            ->assertSee($p['code'])
            ->assertSee('3,000.00')
            ->assertSee('Stock check');

        $this->get('/stockledger?period=all&barcode='.$p['code'])
            ->assertOk()
            ->assertSee('Opening balance')
            ->assertSee('Metal Purchase')
            ->assertSee(e(url('/viewbillwholesale?id='.$p['bill'])), false);
    }

    public function test_the_filament_page_shows_the_summary_and_the_detail(): void
    {
        $p = $this->boughtPiece();

        $this->get(StockLedger::getUrl().'?'.http_build_query(['filters' => ['period' => 'all', 'item' => $p['item']]]))
            ->assertOk()
            ->assertSee($p['code'])
            ->assertSee('3,000.00')
            ->assertSee('Stock check');
    }

    public function test_the_filament_detail_page_lists_the_movements(): void
    {
        $p = $this->boughtPiece();
        $this->sell($p['item'], $p['piece'], '2025-03-10');

        $this->get(StockLedger::getUrl().'?'.http_build_query(['filters' => ['period' => 'all'], 'barcode' => $p['code']]))
            ->assertOk()
            ->assertSee('Opening balance')
            ->assertSee('Metal Purchase')
            ->assertSee('Metal Invoice')
            ->assertSee('Closing balance');
    }
}
