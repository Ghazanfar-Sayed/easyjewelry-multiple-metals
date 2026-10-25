<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\TradingProfitService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "Profit & Lose Calculation Guidance" sheet, figure by figure.
 *
 * ej:seed-pnl-guidance writes the sheet into a branch as real documents; the report must then
 * reproduce every number of the guidance, including the two rules that make it work: an Unfix
 * document contributes only its making (never the gold it is priced at) and its pure weight
 * stays out of "Total Pure Fix".
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TradingProfitAndLossTest.php
 */
class TradingProfitAndLossTest extends TestCase
{
    /** A branch of its own, so the figures cannot be disturbed by other data. */
    private const BRANCH = 3;

    private const DATE = '2026-10-18';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->artisan('ej:seed-pnl-guidance', [
            '--branch' => self::BRANCH,
            '--date' => self::DATE,
            '--fresh' => true,
        ])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_report_reproduces_the_guidance_sheet(): void
    {
        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);

        // ---- sell side: 300 g fixed out, 135,000 gold + 20,000 making = 155,000 ----
        $this->assertSame(
            [
                ['Sales', 'Fix', 100.0, true, 45000.0, 5000.0, 50000.0],
                ['Sales', 'Unfix', 125.0, false, 0.0, 6000.0, 6000.0],
                ['Purchase Return', 'Fix', 50.0, true, 22500.0, 1000.0, 23500.0],
                ['Purchase Return', 'Unfix', 125.0, false, 0.0, 8000.0, 8000.0],
                ['Metal Fixing', 'Sell Position', 150.0, true, 67500.0, 0.0, 67500.0],
            ],
            $this->shape($pnl['sell']['rows'])
        );

        $this->assertEqualsWithDelta(300.0, $pnl['sell']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(135000.0, $pnl['sell']['totals']['gold'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['sell']['totals']['making'], 1e-9);
        $this->assertEqualsWithDelta(155000.0, $pnl['sell']['totals']['total'], 1e-9);

        // ---- buy side: 300 g fixed in, 120,000 gold + 11,000 making = 131,000 ----
        $this->assertSame(
            [
                ['Purchase', 'Fix', 100.0, true, 40000.0, 2500.0, 42500.0],
                ['Purchase', 'Unfix', 125.0, false, 0.0, 3000.0, 3000.0],
                ['Sales Return', 'Fix', 50.0, true, 20000.0, 500.0, 20500.0],
                ['Sales Return', 'Unfix', 125.0, false, 0.0, 5000.0, 5000.0],
                ['Metal Fixing', 'Buy Position', 150.0, true, 60000.0, 0.0, 60000.0],
            ],
            $this->shape($pnl['buy']['rows'])
        );

        $this->assertEqualsWithDelta(300.0, $pnl['buy']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(131000.0, $pnl['buy']['totals']['total'], 1e-9);

        // ---- result ----
        $this->assertEqualsWithDelta(15000.0, $pnl['metal_margin'], 1e-9);
        $this->assertEqualsWithDelta(9000.0, $pnl['making_margin'], 1e-9);
        $this->assertEqualsWithDelta(24000.0, $pnl['gross_profit'], 1e-9);
        $this->assertEqualsWithDelta(4000.0, $pnl['expenses'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['net_profit'], 1e-9);

        $this->assertTrue($pnl['position']['balanced']);
    }

    /**
     * The unfixed documents are priced in the database (125 g of gold each), so a report that
     * simply read `subtotal` would show that gold. It must not: an unfixed document earns its
     * making only.
     */
    public function test_unfixed_documents_contribute_only_their_making(): void
    {
        $priced = (float) DB::table('tbl_invoice')
            ->where('branch', self::BRANCH)
            ->where('invoicetype', 1)
            ->sum(DB::raw('subtotal - subtotalmaking'));

        $this->assertEqualsWithDelta(56250.0, $priced, 1e-9, 'the unfixed sale must carry a gold value in the database');

        $rows = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['sell']['rows'];

        $this->assertSame(0.0, $rows[1]['gold']);
        $this->assertFalse($rows[1]['pure_counted']);
    }

    /**
     * The sell side shows the making cost of what it took out of stock next to the making it
     * charged — a barcode's own making, a non-barcoded item's stock rate on the weight of the
     * line — for reading only: no total and no profit moves.
     */
    public function test_the_sell_side_shows_the_making_cost_of_what_left_stock(): void
    {
        $service = app(TradingProfitService::class);
        $before = $service->summary(self::DATE, self::DATE, self::BRANCH);

        // non-barcoded stock of the seeded item at a known rate: 12.00 per gross gram
        $itemId = (int) DB::table('tbl_invoice_details as d')
            ->join('tbl_invoice as h', 'h.id', '=', 'd.invoice_id')
            ->where('h.branch', self::BRANCH)
            ->where('h.date', self::DATE)
            ->where('h.invoicetype', 1)
            ->value('d.item_id');

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', self::BRANCH)->delete();
        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $itemId, 'rem_qty' => 1, 'rem_gweight' => 200, 'rem_pweight' => 200, 'unitmaking' => 12, 'branch' => self::BRANCH,
        ]);

        // the fixed sale's line becomes a barcoded piece: 100 g at 30.00 making per gram
        $barcoded = DB::table('tbl_item')->insertGetId([
            'karat' => '22', 'item_code' => 'PNLGUIDE-BC', 'description' => 'P&L guidance barcoded piece',
            'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'taxable' => 0,
        ]);
        $barcode = DB::table('tbl_item_barcode')->insertGetId([
            'in_type' => 1, 'in_ref_id' => 0, 'in_ref_details_id' => 0, 'out_type' => 2, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $barcoded, 'barcode' => 'PNLGUIDE-BC', 'description' => 'piece', 'purity' => 0.916,
            'gweight' => 100, 'gweighttag' => 100, 'remarks' => '', 'pweight' => 91.6, 'unitmaking' => 30,
            'branch' => self::BRANCH, 'layaway' => 0, 'available' => 1, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ]);
        $fixSale = DB::table('tbl_invoice')->where('branch', self::BRANCH)->where('date', self::DATE)->where('invoicetype', 2)->value('id');
        DB::table('tbl_invoice_details')->where('invoice_id', $fixSale)->update(['item_id' => $barcoded, 'item_details_id' => $barcode]);

        $gross = fn (string $table, string $parent, string $typeColumn, int $type) => (float) DB::table($table.' as d')
            ->join(str_replace('_details', '', $table).' as h', 'h.id', '=', 'd.'.$parent)
            ->where('h.branch', self::BRANCH)
            ->where('h.date', self::DATE)
            ->where('h.'.$typeColumn, $type)
            ->sum('d.gweight');

        $pnl = $service->summary(self::DATE, self::DATE, self::BRANCH);
        $rows = $pnl['sell']['rows'];

        $this->assertEqualsWithDelta(3000.0, $rows[0]['making_cost'], 1e-6, 'barcode: 30.00 x 100 g');
        $this->assertEqualsWithDelta(12 * $gross('tbl_invoice_details', 'invoice_id', 'invoicetype', 1), $rows[1]['making_cost'], 1e-6);
        $this->assertEqualsWithDelta(12 * $gross('tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 2), $rows[2]['making_cost'], 1e-6);
        $this->assertEqualsWithDelta(12 * $gross('tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 1), $rows[3]['making_cost'], 1e-6);
        $this->assertSame(0.0, $rows[4]['making_cost'], 'a fixing moves no piece');
        $this->assertEqualsWithDelta(array_sum(array_column($rows, 'making_cost')), $pnl['sell']['totals']['making_cost'], 1e-6);

        // the buy side has none: the making of a purchase IS its cost
        $this->assertSame([null, null, null, null, 0.0], array_column($pnl['buy']['rows'], 'making_cost'));

        // the grid under the two sides: grams and totals per side, making sold against its cost
        $ss = $pnl['sides_summary'];
        $this->assertEqualsWithDelta(300.0, $ss['sales']['pure'], 1e-9);
        $this->assertEqualsWithDelta(155000.0, $ss['sales']['amount'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $ss['sales']['making'], 1e-9);
        $this->assertEqualsWithDelta($pnl['sell']['totals']['making_cost'], $ss['sales']['making_cost'], 1e-9);
        $this->assertEqualsWithDelta(20000.0 - $pnl['sell']['totals']['making_cost'], $ss['sales']['pnl'], 1e-9);
        $this->assertEqualsWithDelta(300.0, $ss['purchase']['pure'], 1e-9);
        $this->assertEqualsWithDelta(131000.0, $ss['purchase']['amount'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $ss['difference']['pure'], 1e-9, 'purchase - sales');
        $this->assertEqualsWithDelta(24000.0, $ss['difference']['amount'], 1e-9, 'sales - purchase');
        $this->assertEqualsWithDelta($ss['sales']['pnl'], $ss['difference']['pnl'], 1e-9);

        // for reading only
        $this->assertSame($this->shape($before['sell']['rows']), $this->shape($rows));
        $this->assertEqualsWithDelta($before['sell']['totals']['total'], $pnl['sell']['totals']['total'], 1e-9);
        $this->assertEqualsWithDelta($before['net_profit'], $pnl['net_profit'], 1e-9);
    }

    /**
     * The summary grid at the foot of the page is the guidance sheet's own one: Sales and
     * Purchase are shown but never summed (they are the inputs of Gross Profit), and the two
     * amount columns of every line below them add up to exactly the net profit — "sum all".
     */
    public function test_the_summary_amount_columns_add_up_to_the_net_profit(): void
    {
        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);
        $rows = collect($pnl['summary']['rows'])->keyBy('label');

        $this->assertSame(
            ['Sales', 'Purchase', 'Gross Profit', 'Metal Exchange Gain & Loss', 'Revaluation Gain & Loss', 'All Expenses'],
            $rows->keys()->all()
        );

        // Sales / Purchase are the two sides of the report, unchanged
        $this->assertEqualsWithDelta(300.0, $rows['Sales']['metal'], 1e-9);
        $this->assertEqualsWithDelta(135000.0, $rows['Sales']['gold'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $rows['Sales']['amount'], 1e-9);
        $this->assertEqualsWithDelta(300.0, $rows['Purchase']['metal'], 1e-9);
        $this->assertEqualsWithDelta(120000.0, $rows['Purchase']['gold'], 1e-9);
        $this->assertEqualsWithDelta(11000.0, $rows['Purchase']['amount'], 1e-9, 'the making paid on purchases');
        $this->assertFalse($rows['Sales']['counted']);
        $this->assertFalse($rows['Purchase']['counted']);

        // Gross Profit: amounts are sales - purchase, the metal is purchase - sales
        $this->assertEqualsWithDelta(0.0, $rows['Gross Profit']['metal'], 1e-9);
        $this->assertEqualsWithDelta(15000.0, $rows['Gross Profit']['gold'], 1e-9);
        $this->assertEqualsWithDelta(9000.0, $rows['Gross Profit']['amount'], 1e-9);

        // the expense line carries its own minus sign, so the column really does sum
        $this->assertEqualsWithDelta(-4000.0, $rows['All Expenses']['amount'], 1e-9);
        $this->assertNull($rows['All Expenses']['metal'], 'a cheque has no weight');
        $this->assertNull($rows['Metal Exchange Gain & Loss']['gold'], 'an exchange has no gold value');
        $this->assertNull($rows['Revaluation Gain & Loss']['gold'], 'a revaluation has no gold value');

        $sum = 0.0;

        foreach ($pnl['summary']['rows'] as $row) {
            if ($row['counted']) {
                $sum += (float) $row['gold'] + (float) $row['amount'];
            }
        }

        $this->assertEqualsWithDelta($pnl['net_profit'], $sum, 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['summary']['net_profit'], 1e-9);
    }

    /**
     * An exchange re-weighs stock into other pieces: nothing is sold, so what the period gains
     * or loses is the metal that came back in less the metal that went out, and the same on the
     * making. The making difference is a result of the period and moves the net profit.
     */
    public function test_an_exchange_is_the_metal_and_making_it_gained_or_lost(): void
    {
        $before = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['net_profit'];

        $id = DB::table('tbl_exchange_metal')->insertGetId([
            'date' => self::DATE,
            'memo' => 'PNL-GUIDE exchange',
            'party' => 0,
            'branch' => self::BRANCH,
            'creator' => 0,
            'created_at' => now(),
        ]);

        foreach ([[1, 100.0, 95.0, 700.0], [2, 98.0, 93.1, 900.0]] as [$type, $gweight, $pweight, $making]) {
            DB::table('tbl_exchange_metal_details')->insert([
                'exchange_metal_id' => $id,
                'item_id' => 0,
                'item_details_id' => 0,
                'description' => 'exchange line',
                'purity' => 0.95,
                'quantity' => 1,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'unitmaking' => $making / $gweight,
                'totalmaking' => $making,
                'branch' => self::BRANCH,
                'type' => $type,
            ]);
        }

        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(1, $pnl['metal_exchange']['documents']);
        $this->assertEqualsWithDelta(-1.9, $pnl['metal_exchange']['pure'], 1e-9, '93.1 g in against 95 g out');
        $this->assertEqualsWithDelta(200.0, $pnl['metal_exchange']['making'], 1e-9, '900 in against 700 out');
        $this->assertEqualsWithDelta($before + 200.0, $pnl['net_profit'], 1e-9);

        // another branch's report must not see it
        $other = DB::table('tbl_branch')->where('id', '<>', self::BRANCH)->value('id');
        $this->assertSame(0, app(TradingProfitService::class)->summary(self::DATE, self::DATE, $other)['metal_exchange']['documents']);
    }

    /** A revaluation only counts once it is posted: a draft has not touched stock yet. */
    public function test_only_a_posted_revaluation_is_a_gain_or_a_loss(): void
    {
        $service = app(TradingProfitService::class);
        $before = $service->summary(self::DATE, self::DATE, self::BRANCH)['net_profit'];

        $write = fn (int $status) => DB::table('tbl_metal_revaluation')->insert([
            'reference' => 'PNL-GUIDE',
            'date' => self::DATE,
            'branch' => self::BRANCH,
            'status' => $status,
            'line_count' => 1,
            'old_gweight' => 100.0,
            'new_gweight' => 102.0,
            'old_pweight' => 95.0,
            'new_pweight' => 96.9,
            'old_making' => 500.0,
            'new_making' => 650.0,
            'weight_difference' => 2.0,
            'amount_difference' => 150.0,
            'created_at' => now(),
        ]);

        $write(MetalRevaluation::STATUS_DRAFT);

        $draft = $service->summary(self::DATE, self::DATE, self::BRANCH);
        $this->assertSame(0, $draft['revaluation']['documents'], 'a draft has changed no stock');
        $this->assertEqualsWithDelta($before, $draft['net_profit'], 1e-9);

        $write(MetalRevaluation::STATUS_POSTED);

        $posted = $service->summary(self::DATE, self::DATE, self::BRANCH);
        $this->assertSame(1, $posted['revaluation']['documents']);
        $this->assertEqualsWithDelta(1.9, $posted['revaluation']['pure'], 1e-9);
        $this->assertEqualsWithDelta(150.0, $posted['revaluation']['making'], 1e-9);
        $this->assertEqualsWithDelta($before + 150.0, $posted['net_profit'], 1e-9);
    }

    public function test_both_pages_render_the_summary(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
            ->assertOk()
            ->assertSee('Making Cost')
            ->assertSee('Making Sales Amount')
            ->assertSee('Summary Report Profit &amp; Loss', false)
            ->assertSee('Metal Exchange Gain &amp; Loss', false)
            ->assertSee('Revaluation Gain &amp; Loss', false)
            ->assertSee('All Expenses');

        Livewire::actingAs($admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('Making Cost')
            ->assertSee('Making Sales Amount')
            ->assertSee('Summary Report Profit & Loss')
            ->assertSee('Metal Exchange Gain & Loss')
            ->assertSee('Revaluation Gain & Loss');
    }

    public function test_both_pages_render_the_net_profit(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
            ->assertOk()
            ->assertSee('Net Profit')
            ->assertSee('20,000.00');

        Livewire::actingAs($admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('155,000.00')
            ->assertSee('131,000.00')
            ->assertSee('20,000.00');
    }

    /**
     * A document's metalozrate has to agree with the way every page values a line:
     *
     *     metalvalue = pweight / grams_per_ounce_rate * metalozrate
     *
     * cfg('grams_per_ounce_rate') is NOT 31.1035 — SiteConfig multiplies the stored value by
     * 0.27218291 (= 1 / $usd_aed_rate), so the USD -> AED conversion already sits in that divisor
     * and nothing may apply it a second time. The seeded documents are therefore written with
     * `metalozrate = rate per pure gram * cfg('grams_per_ounce_rate')`, and this pins that down:
     * get it wrong and the forms restate the making of every seeded document when it is reopened.
     */
    public function test_the_seeded_rates_value_the_gold_the_way_the_pages_do(): void
    {
        $gpo = (float) cfg('grams_per_ounce_rate');

        $this->assertEqualsWithDelta(
            31.1035 / (float) cfg('usd_aed_rate'),
            $gpo,
            0.0001,
            'the divisor every page uses already carries the $/AED conversion'
        );

        foreach ([['tbl_invoice', 450.0], ['tbl_bill', 400.0]] as [$table, $perPureGram]) {
            $row = DB::table($table)->where('branch', self::BRANCH)->first();

            // what the page works out for one pure gram from the stored rate
            $this->assertEqualsWithDelta(
                $perPureGram,
                (1 / $gpo) * (float) $row->metalozrate,
                0.0001,
                $table.' prices a pure gram at '.$perPureGram
            );

            // ... and it agrees with the gram rate stored next to it
            $this->assertEqualsWithDelta($perPureGram, (float) $row->metalgrate, 0.0001);
        }

        // the metal value of the seeded fix invoice is the 45,000 the guidance sheet shows
        $invoice = DB::table('tbl_invoice')->where('branch', self::BRANCH)->where('invoicetype', 2)->first();
        $this->assertEqualsWithDelta(
            45000.0,
            ((float) $invoice->totalpweight / $gpo) * (float) $invoice->metalozrate,
            0.01
        );
        $this->assertEqualsWithDelta(5000.0, (float) $invoice->subtotalmaking, 0.01);
    }

    /**
     * tbl_expense names its two account columns the opposite way round to what they hold.
     *
     * enterexpense.php fills `expense_account` from fetchselectaccount($branch, 1) — the BANK the
     * cheque is drawn on, which fetchaccountbals() subtracts the total from — and `bank_account`
     * from fetchselectaccount($branch, 2), the expense account being charged, which it adds to.
     * Reading `expense_account` for the cost of the period therefore always returns 0.
     */
    public function test_expenses_are_read_from_the_account_the_cheque_charges(): void
    {
        $line = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->where('m.branch', self::BRANCH)
            ->select('e.expense_account', 'e.bank_account', 'e.subtotal')
            ->firstOrFail();

        $types = DB::table('tbl_account')->whereIn('id', [$line->expense_account, $line->bank_account])->pluck('type', 'id');

        $this->assertSame(1, (int) $types[$line->expense_account], 'expense_account holds the bank');
        $this->assertSame(2, (int) $types[$line->bank_account], 'bank_account holds the expense account');

        $this->assertEqualsWithDelta(
            4000.0,
            app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['expenses'],
            0.01
        );
    }

    /** A cheque counts for the branch of its document, not the branch its account was set up in. */
    public function test_expenses_follow_the_branch_of_the_cheque(): void
    {
        $service = app(TradingProfitService::class);

        $this->assertEqualsWithDelta(4000.0, $service->summary(self::DATE, self::DATE, self::BRANCH)['expenses'], 0.01);
        $this->assertEqualsWithDelta(4000.0, $service->summary(self::DATE, self::DATE, null)['expenses'], 0.01);

        // another branch's report must not pick it up
        $other = DB::table('tbl_branch')->where('id', '<>', self::BRANCH)->value('id');
        $this->assertEqualsWithDelta(0.0, $service->summary(self::DATE, self::DATE, $other)['expenses'], 0.01);
    }

    /** @return list<array{0:string,1:string,2:float,3:bool,4:float,5:float,6:float}> */
    private function shape(array $rows): array
    {
        return array_map(fn (array $r) => [
            $r['label'], $r['type'], round($r['pure'], 6), $r['pure_counted'],
            round($r['gold'], 6), round($r['making'], 6), round($r['total'], 6),
        ], $rows);
    }
}
