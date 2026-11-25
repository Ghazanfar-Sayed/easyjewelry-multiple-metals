<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Models\Invoice;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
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
    use InsertsLegacyRows;

    /** A branch of its own, so the figures cannot be disturbed by other data. */
    private const BRANCH = 3;

    private const DATE = '2026-10-18';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        // the branch trades Gold only, so the pages have no metal tabs and read exactly as before the
        // metal types (the tabs are TradingProfitMetalTabsTest's)
        DB::table('tbl_branch_metal_type')->where('branch_id', self::BRANCH)->delete();
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => self::BRANCH, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        $this->artisan('ej:seed-pnl-guidance', [
            '--branch' => self::BRANCH,
            '--date' => self::DATE,
            '--fresh' => true,
        ])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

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

        // ---- buy side: priced gold only, 300 g fixed in = 120,000 (no Unfix line, no making) ----
        $this->assertSame(
            [
                ['Purchase', 'Fix', 100.0, true, 40000.0, 0.0, 40000.0],
                ['Sales Return', 'Fix', 50.0, true, 20000.0, 0.0, 20000.0],
                ['Metal Fixing', 'Buy Position', 150.0, true, 60000.0, 0.0, 60000.0],
            ],
            $this->shape($pnl['buy']['rows'])
        );

        $this->assertEqualsWithDelta(300.0, $pnl['buy']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $pnl['buy']['totals']['pure_unfixed'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $pnl['buy']['totals']['making'], 1e-9);
        $this->assertEqualsWithDelta(120000.0, $pnl['buy']['totals']['total'], 1e-9);

        // ---- result ----
        $this->assertEqualsWithDelta(15000.0, $pnl['metal_margin'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $pnl['making_margin'], 1e-9);
        $this->assertEqualsWithDelta(35000.0, $pnl['gross_profit'], 1e-9);
        $this->assertEqualsWithDelta(4000.0, $pnl['expenses'], 1e-9);
        $this->assertEqualsWithDelta(31000.0, $pnl['net_profit'], 1e-9);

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

        // the buy side has none: it carries no making at all
        $this->assertSame([null, null, 0.0], array_column($pnl['buy']['rows'], 'making_cost'));

        // Gold Summary under the two sides: grams and gold value per side, and the difference
        $gs = $pnl['gold_summary'];
        $this->assertEqualsWithDelta(300.0, $gs['sales']['pure'], 1e-9);
        $this->assertEqualsWithDelta(135000.0, $gs['sales']['amount'], 1e-9, 'gold only, the making is in the Making Summary');
        $this->assertEqualsWithDelta(300.0, $gs['purchase']['pure'], 1e-9);
        $this->assertEqualsWithDelta(120000.0, $gs['purchase']['amount'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $gs['difference']['pure'], 1e-9, 'purchase - sales');
        $this->assertEqualsWithDelta(15000.0, $gs['difference']['amount'], 1e-9, 'sales - purchase');

        // Making Summary: the making charged on what went out against its making cost
        $ms = $pnl['making_summary'];
        $this->assertEqualsWithDelta($pnl['sell']['totals']['making_cost'], $ms['cost'], 1e-9);
        $this->assertEqualsWithDelta(20000.0, $ms['sell'], 1e-9);
        $this->assertEqualsWithDelta(20000.0 - $pnl['sell']['totals']['making_cost'], $ms['pnl'], 1e-9);

        // for reading only
        $this->assertSame($this->shape($before['sell']['rows']), $this->shape($rows));
        $this->assertEqualsWithDelta($before['sell']['totals']['total'], $pnl['sell']['totals']['total'], 1e-9);
        $this->assertEqualsWithDelta($before['net_profit'], $pnl['net_profit'], 1e-9);
    }

    /**
     * Selling the last gram of a non-barcoded item leaves its stock rows at 0 g but still carrying
     * the rate they had (a stock OUT leaves the rate alone), so the making cost of that sale is
     * that rate on the weight sold, not 0 / 0 = nothing.
     */
    public function test_a_sold_out_item_still_carries_its_making_cost(): void
    {
        $itemId = (int) DB::table('tbl_invoice_details as d')
            ->join('tbl_invoice as h', 'h.id', '=', 'd.invoice_id')
            ->where('h.branch', self::BRANCH)
            ->where('h.date', self::DATE)
            ->where('h.invoicetype', 1)
            ->value('d.item_id');

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', self::BRANCH)->delete();
        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $itemId, 'rem_qty' => 0, 'rem_gweight' => 0, 'rem_pweight' => 0, 'unitmaking' => 10, 'branch' => self::BRANCH,
        ]);

        $sold = (float) DB::table('tbl_invoice_details as d')
            ->join('tbl_invoice as h', 'h.id', '=', 'd.invoice_id')
            ->where('h.branch', self::BRANCH)
            ->where('h.date', self::DATE)
            ->where('h.invoicetype', 1)
            ->where('d.item_id', $itemId)
            ->sum('d.gweight');

        $this->assertGreaterThan(0.0, $sold);
        $this->assertSame(0.0, fetchnonbarcodemakingrate($itemId, self::BRANCH), 'the shared helper still reads 0 on an empty stock');

        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);

        $this->assertEqualsWithDelta(10 * $sold, $pnl['sell']['rows'][1]['making_cost'], 1e-6, 'Sales Unfix: 10.00 x the grams sold');
        $this->assertEqualsWithDelta($pnl['sell']['totals']['making_cost'], $pnl['making_summary']['cost'], 1e-9);
        $this->assertEqualsWithDelta($pnl['making_summary']['sell'] - $pnl['making_summary']['cost'], $pnl['making_summary']['pnl'], 1e-9);
    }

    /**
     * Editing or deleting a sale puts its grams back in stock at the rate they left at. Blending in
     * the line's own making — what the customer was charged — turned a 4.00 stock rate into 10.00:
     * 10 g bought at 4.00, 5 g sold at 16.00, then the sale edited to 10 g at 6.00, so the making
     * cost of the sale read 100.00 against the 40.00 the bill paid.
     */
    public function test_editing_or_deleting_a_sale_leaves_the_stock_making_rate_alone(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($admin);

        $invoice = fn (int $type) => (int) DB::table('tbl_invoice')
            ->where('branch', self::BRANCH)->where('date', self::DATE)->where('invoicetype', $type)->value('id');
        $itemId = (int) DB::table('tbl_invoice_details')->where('invoice_id', $invoice(1))->value('item_id');
        // the seeder's own item is written with barcodeable 0, which the stock writers skip
        DB::table('tbl_item')->where('id', $itemId)->update(['barcodeable' => 2]);
        $stock = fn () => DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', self::BRANCH)
            ->selectRaw('sum(rem_gweight) as g, min(unitmaking) as low, max(unitmaking) as high')->first();

        // 10 g bought at 4.00 and 5 g of it sold at 16.00 on the given invoice
        $sell5At16 = function (int $invoiceId) use ($itemId) {
            DB::table('tbl_invoice_details')->where('invoice_id', $invoiceId)->delete();
            DB::table('tbl_invoice_details')->insert([
                'invoice_id' => $invoiceId, 'item_id' => $itemId, 'item_details_id' => $itemId, 'description' => 'gold bar',
                'purity' => 1, 'quantity' => 1, 'gweight' => 5, 'pweight' => 5, 'unitmaking' => 16, 'totalmaking' => 80,
                'subtotal' => 80, 'vat' => 0, 'total' => 80, 'branch' => self::BRANCH,
            ]);
            DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', self::BRANCH)->delete();
            DB::table('tbl_item_nonbarcode')->insert([
                'item_id' => $itemId, 'rem_qty' => 1, 'rem_gweight' => 5, 'rem_pweight' => 5, 'unitmaking' => 4, 'branch' => self::BRANCH,
            ]);
        };

        // ---- Filament edit: the sale becomes 10 g at 6.00 ----
        $sell5At16($invoice(1));
        InvoiceSaver::update(Invoice::findOrFail($invoice(1)), [
            'invoicetype' => 1,
            'date' => self::DATE,
            'party' => DB::table('tbl_invoice')->where('id', $invoice(1))->value('party'),
            'currency' => DB::table('tbl_invoice')->where('id', $invoice(1))->value('currency'),
            'items' => [[
                'barcodeable' => 2, 'item_id' => $itemId, 'description' => 'gold bar', 'purity' => 1, 'quantity' => 1,
                'gweight' => 10, 'pweight' => 10, 'unitmaking' => 6, 'totalmaking' => 60, 'subtotal' => 60, 'vat' => 0, 'total' => 60,
            ]],
            'payments' => [],
        ]);

        $after = $stock();
        $this->assertEqualsWithDelta(0.0, (float) $after->g, 1e-9, 'all 10 g sold');
        $this->assertEqualsWithDelta(4.0, (float) $after->low, 1e-9, 'not (5 x 4 + 5 x 16) / 10 = 10.00');
        $this->assertEqualsWithDelta(4.0, (float) $after->high, 1e-9);

        $pnl = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH);
        $this->assertEqualsWithDelta(40.0, $pnl['sell']['rows'][1]['making_cost'], 1e-9, 'the 40.00 the bill paid');

        // ---- Classic delete (ajaxdelete type 9) ----
        $this->post('/ajax/ajaxdelete', ['id' => $invoice(1), 'type' => 9, 'void_reason' => 'test'])->assertOk();

        $after = $stock();
        $this->assertEqualsWithDelta(10.0, (float) $after->g, 1e-9);
        $this->assertEqualsWithDelta(4.0, (float) $after->high, 1e-9, 'Classic delete');

        // ---- Filament delete (LegacyDeleter) ----
        $sell5At16($invoice(2));
        \App\Support\VoidRegister::setReason('test'); // FTA plan F16: a voided invoice needs a reason
        app(LegacyDeleter::class)->deleteInvoice($invoice(2), (int) $admin->getKey());

        $after = $stock();
        $this->assertEqualsWithDelta(10.0, (float) $after->g, 1e-9);
        $this->assertEqualsWithDelta(4.0, (float) $after->high, 1e-9, 'Filament delete');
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

    /** The page has the Gold Summary and the Making Summary, and no summary report. */
    public function test_both_pages_render_the_gold_and_making_summaries_without_the_summary_report(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $classic = $this->actingAs($admin)
            ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
            ->assertOk()
            ->assertSee('Making Cost')
            ->assertSee('Gold Summary')
            ->assertSee('Making Summary')
            ->assertSee('Profit &amp; Loss</th>', false)
            ->assertDontSee('Making Sales Amount')
            ->assertDontSee('Summary Report Profit')
            ->assertDontSee('All Expenses');

        // only the sales table has a Total Pure Fix row: on the purchase side it is the Purchase Summary line again
        $this->assertSame(1, substr_count($classic->getContent(), 'Total Pure Fix</td>'));

        $filament = Livewire::actingAs($admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('Making Cost')
            ->assertSee('Gold Summary')
            ->assertSee('Making Summary')
            ->assertSee('Profit &amp; Loss</th>', false)
            ->assertDontSee('Making Sales Amount')
            ->assertDontSee('Summary Report Profit')
            ->assertDontSee('All Expenses');

        $this->assertSame(1, substr_count($filament->html(), 'Total Pure Fix</td>'));
    }

    public function test_both_pages_render_the_side_totals_and_their_difference(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
            ->assertOk()
            ->assertSee('155,000.00')
            ->assertSee('120,000.00')
            ->assertSee('15,000.00')
            ->assertDontSee('>35,000.00<', false)
            ->assertDontSee('131,000.00');

        Livewire::actingAs($admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertSee('155,000.00')
            ->assertSee('120,000.00')
            ->assertSee('15,000.00')
            ->assertDontSee('>35,000.00<', false)
            ->assertDontSee('131,000.00');
    }

    /** Under the Making Summary: each figure on its own row, on both pages. */
    public function test_both_pages_render_revaluation_metal_exchange_and_total_expenses_in_their_own_section(): void
    {
        $this->seedExtras();

        foreach ($this->bothPages() as $page => $html) {
            $this->assertSame(
                [
                    'Revaluation Gain & Loss '.$this->grams(1.5).' 300.00',
                    'Metal Exchange Gain & Loss '.$this->grams(-2).' 200.00',
                    'Total Expenses 4,000.00',
                ],
                $this->sectionRows($html),
                $page
            );

            $this->assertLessThan(
                strpos($html, 'Revaluation, Metal Exchange &amp; Expenses'),
                strpos($html, 'Making Summary'),
                $page.': it comes after the Making Summary'
            );
        }
    }

    /** Both stock results are signed; the expenses are a plain total, not a minus. */
    public function test_a_loss_reads_negative_and_the_expenses_stay_a_plain_total(): void
    {
        $this->seedExtras();

        $this->row('tbl_metal_revaluation', [
            'reference' => 'PNL-GUIDE', 'date' => self::DATE, 'branch' => self::BRANCH, 'status' => MetalRevaluation::STATUS_POSTED,
            'old_pweight' => 100.0, 'new_pweight' => 97.5, 'old_gweight' => 100.0, 'new_gweight' => 97.5,
            'old_making' => 1000.0, 'new_making' => 200.0, 'amount_difference' => -800.0, 'created_at' => now(),
        ]);

        foreach ($this->bothPages() as $page => $html) {
            $this->assertSame(
                [
                    'Revaluation Gain & Loss '.$this->grams(-1).' -500.00',
                    'Metal Exchange Gain & Loss '.$this->grams(-2).' 200.00',
                    'Total Expenses 4,000.00',
                ],
                $this->sectionRows($html),
                $page
            );
        }
    }

    /** The Trial Balance reads the same period and branch: VAT left out, a cheque at its own rate, journals both ways. */
    public function test_total_expenses_agrees_with_the_expense_lines_of_the_trial_balance(): void
    {
        $cheque = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->where('m.branch', self::BRANCH)
            ->select('e.expense_id', 'e.expense_account as bank', 'e.bank_account as account')
            ->firstOrFail();

        $this->row('tbl_expense', [
            'expense_id' => $cheque->expense_id, 'date' => self::DATE, 'expense_account' => $cheque->bank, 'bank_account' => $cheque->account,
            'currency' => 1, 'exchangerate' => 3.67, 'subtotal' => 100, 'vat' => 5, 'total' => 105,
        ]);

        foreach ([[$cheque->bank, $cheque->account, 500], [$cheque->account, $cheque->bank, 100]] as [$from, $to, $amount]) {
            $this->row('tbl_journal', [
                'date' => self::DATE, 'from_account' => $from, 'from_party' => 0, 'to_account' => $to, 'to_party' => 0,
                'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'branch' => self::BRANCH,
            ]);
        }

        $expenses = app(TradingProfitService::class)->summary(self::DATE, self::DATE, self::BRANCH)['expenses'];

        $this->assertEqualsWithDelta(4000 + 367 + 500 - 100, $expenses, 0.01);

        $names = DB::table('tbl_account')->where('type', 2)->pluck('name')->all();
        $lines = collect((new TrialBalanceService)->build(self::DATE, self::DATE, self::BRANCH)['rows'])
            ->filter(fn (array $row) => in_array($row['label'], $names, true));

        $this->assertEqualsWithDelta($expenses, $lines->sum('debit') - $lines->sum('credit'), 0.01);
    }

    /** An opening on an Expense account is a balance brought forward, not a cost of the period. */
    public function test_the_opening_of_an_expense_account_is_not_part_of_the_total(): void
    {
        $service = app(TradingProfitService::class);
        $period = $service->summary(self::DATE, self::DATE, self::BRANCH)['expenses'];
        $everything = $service->summary(null, null, self::BRANCH)['expenses'];

        DB::table('tbl_account')->where('type', 2)->update(['currency_opening_balance' => 9999]);

        $this->assertEqualsWithDelta($period, $service->summary(self::DATE, self::DATE, self::BRANCH)['expenses'], 0.01);
        $this->assertEqualsWithDelta($everything, $service->summary(null, null, self::BRANCH)['expenses'], 0.01);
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

    /** The guidance sheet again, with its metal exchange and posted revaluation. */
    private function seedExtras(): void
    {
        $this->artisan('ej:seed-pnl-guidance', [
            '--branch' => self::BRANCH,
            '--date' => self::DATE,
            '--fresh' => true,
            '--extras' => true,
        ])->assertSuccessful();
    }

    /** @return array{classic: string, filament: string} the rendered HTML of the report on each page */
    private function bothPages(): array
    {
        $admin = User::where('role', 1)->firstOrFail();

        return [
            'classic' => (string) $this->actingAs($admin)
                ->get('/tradingprofitandloss?fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH)
                ->assertOk()
                ->getContent(),
            'filament' => Livewire::actingAs($admin)
                ->test(TradingProfitAndLoss::class, ['filters' => ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
                ->assertOk()
                ->html(),
        ];
    }

    /** @return list<string> the body rows of the section, each as its label and figures in plain text */
    private function sectionRows(string $html): array
    {
        $start = strpos($html, 'Revaluation, Metal Exchange &amp; Expenses');
        $this->assertNotFalse($start, 'the section is on the page');

        $table = substr($html, $start, strpos($html, '</table>', $start) - $start);
        preg_match_all('#<tr\b.*?</tr>#s', substr($table, (int) strpos($table, '<tbody>')), $rows);

        return array_map(
            fn (string $row) => trim(preg_replace('/\s+/', ' ', str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($row))))),
            $rows[0]
        );
    }

    private function grams(float $weight): string
    {
        return number_format($weight, (int) cfg('weight_accuracy')).' g';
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
