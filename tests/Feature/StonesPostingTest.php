<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SalesAnalysisService;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Services\YearEndStatementService;
use App\Support\AccountCodes;
use App\Support\BalanceCache;
use App\Support\DocumentFixing;
use App\Support\TaxCodeStamper;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones on the books (App\Support\Stones): the stone value of a bill / invoice is its own trial-balance
 * line, Sales — Stones (4015) / Purchases — Stones (5015), apart from the metal and the making, never taxed.
 * The header totalmaking already carries it, so the party moves as before. On a branch of its own, one of
 * each (all AED, taxed at 5%):
 *
 *   Fix invoice    subtotal 10,000 = metal 8,700 + making 1,000 + stones 300; VAT 5% × 9,700 = 485
 *   Unfix invoice  making 2,000 + VAT 100 + stones 400 = totalmaking 2,500
 *   Fix bill       subtotal 8,000 = metal 7,300 + making 500 + stones 200; VAT 5% × 7,800 = 390
 *   Unfix bill     making 600 + VAT 30 + stones 150 = totalmaking 780
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesPostingTest.php
 */
class StonesPostingTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $customer;

    private int $supplier;

    /** @var array<string, int> */
    private array $doc = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'Stones Test Branch']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'Stones Customer', 'contact_number' => 'ST-'.uniqid(), 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'Stones Supplier', 'contact_number' => 'ST-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);

        $this->doc['fix_invoice'] = $this->document('invoice', 2, '2026-02-01', $this->customer, subtotal: 10000, making: 1000, stones: 300, vat: 485, totalmaking: 1300);
        $this->doc['unfix_invoice'] = $this->document('invoice', 1, '2026-02-02', $this->customer, subtotal: 7400, making: 2000, stones: 400, vat: 100, totalmaking: 2500);
        $this->doc['fix_bill'] = $this->document('bill', 2, '2026-03-01', $this->supplier, subtotal: 8000, making: 500, stones: 200, vat: 390, totalmaking: 700);
        $this->doc['unfix_bill'] = $this->document('bill', 1, '2026-03-02', $this->supplier, subtotal: 4000, making: 600, stones: 150, vat: 30, totalmaking: 780);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_the_stones_post_to_their_own_lines_and_the_trial_balance_balances(): void
    {
        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $this->assertEqualsWithDelta([
            'Parties — Business' => -(8390 + 780),
            'Parties — Retail' => 10485 + 2500,
            'Purchases — Making' => 500 + 600,
            'Purchases — Metal' => 7300,
            'Purchases — Stones' => 200 + 150,
            'Sales — Making' => -(1000 + 2000),
            'Sales — Metal' => -8700,
            'Sales — Stones' => -(300 + 400),
            'VAT Payable' => -(485 + 100) + 390 + 30,
        ], $this->lines($tb), 1e-6);

        // right after the making line of its side, with its own number
        $keys = array_column($tb['rows'], 'key');
        $this->assertSame(array_search('sales_making', $keys, true) + 1, array_search('sales_stone', $keys, true));
        $this->assertSame(array_search('purchase_making', $keys, true) + 1, array_search('purchase_stone', $keys, true));
        $codes = array_column($tb['rows'], 'code', 'key');
        $this->assertSame(['4015', '5015'], [$codes['sales_stone'], $codes['purchase_stone']]);
        $this->assertSame('4015', AccountCodes::system('sales_stone'));
    }

    public function test_the_general_ledger_and_the_profit_and_loss_carry_the_stone_lines(): void
    {
        $ledger = app(TrialBalanceService::class)->ledger('2026-01-01', '2026-12-31', $this->branch);
        $this->assertTrue($ledger['balanced']);
        $accounts = array_column($ledger['accounts'], null, 'id');
        $this->assertEqualsWithDelta(700, array_sum(array_column($accounts['4015']['lines'], 'credit')), 1e-6);
        $this->assertEqualsWithDelta(350, array_sum(array_column($accounts['5015']['lines'], 'debit')), 1e-6);

        $pnl = app(YearEndStatementService::class)->profitAndLoss($this->build()['rows']);
        $this->assertContains('sales_stone', array_column($pnl['sections']['income']['rows'], 'key'));
        $this->assertContains('purchase_stone', array_column($pnl['sections']['cost']['rows'], 'key'));
    }

    public function test_the_trading_profit_values_the_metal_without_the_stones_and_earns_them_on_the_sell_side(): void
    {
        $pnl = app(TradingProfitService::class)->summary('2026-01-01', '2026-12-31', $this->branch);
        [$fix, $unfix] = $pnl['sell']['rows'];

        $this->assertEqualsWithDelta([8700, 1000, 300, 10000], [$fix['gold'], $fix['making'], $fix['stones'], $fix['total']], 1e-6);
        $this->assertEqualsWithDelta([0, 2000, 400, 2400], [$unfix['gold'], $unfix['making'], $unfix['stones'], $unfix['total']], 1e-6);
        $this->assertEqualsWithDelta(700, $pnl['sell']['totals']['stones'], 1e-6);

        // the buy side is priced metal only
        $purchase = $pnl['buy']['rows'][0];
        $this->assertEqualsWithDelta([7300, 0, 7300], [$purchase['gold'], $purchase['stones'], $purchase['total']], 1e-6);
    }

    public function test_the_sales_analysis_splits_metal_making_and_stones_and_leaves_the_stones_out_of_the_vat(): void
    {
        $rows = array_column(app(SalesAnalysisService::class)->byDocument('2026-01-01', '2026-12-31', $this->branch)['rows'], null, 'id');

        $fix = $rows[$this->doc['fix_invoice']];
        $this->assertEqualsWithDelta([8700, 1000, 300, 10000, 485], [$fix['gold'], $fix['making'], $fix['stones'], $fix['net'], $fix['vat']], 1e-6);

        $unfix = $rows[$this->doc['unfix_invoice']];
        $this->assertEqualsWithDelta([0, 2000, 400, 100, 2500], [$unfix['gold'], $unfix['making'], $unfix['stones'], $unfix['vat'], $unfix['value']], 1e-6);
    }

    public function test_the_analysis_reports_show_a_stones_column_once_a_document_has_stones(): void
    {
        $sales = app(SalesAnalysisService::class);
        $this->assertSame(['gold', 'making', 'stones', 'net'], $sales->withStones(['gold', 'making', 'net']));
        $this->assertSame(['making', 'stones', 'vat', 'value'], $sales->withStones(['making', 'vat', 'value']));
        // no money total that adds the stones: the columns stay as they were
        $this->assertSame(['gweight', 'making'], $sales->withStones(['gweight', 'making']));

        $this->actingAs(User::where('role', 1)->firstOrFail())
            ->get('/salesreportbymonth?fromdate=01/01/2026&todate=31/12/2026')
            ->assertOk()
            ->assertSee('<th>Stones</th>', false);
    }

    public function test_a_classic_post_hands_its_stones_to_the_document_fixing(): void
    {
        $request = Request::create('/', 'POST', [
            'item_id' => [1], 'productpweight' => ['10'], 'productsubtotal' => ['5,000'], 'producttotalmaking' => ['500'], 'productstonevalue' => ['200'],
        ]);

        $this->assertEqualsWithDelta(200, DocumentFixing::requestLines($request)[0]['stone_value'], 1e-9);
    }

    public function test_voiding_a_bill_zeroes_its_stones(): void
    {
        VoidedDocument::zero(LegacyDeleter::BILL, $this->doc['fix_bill'], 1, 'stones test');

        $this->assertEqualsWithDelta(0, (float) DB::table('tbl_bill')->where('id', $this->doc['fix_bill'])->value('totalstonevalue'), 1e-9);
        $line = DB::table('tbl_bill_details')->where('bill_id', $this->doc['fix_bill'])->first();
        $this->assertEqualsWithDelta([0, 0, 0], [(float) $line->stone_weight, (float) $line->stone_rate, (float) $line->stone_value], 1e-9);
    }

    public function test_settling_a_tax_code_override_keeps_the_stones_in_the_total_making(): void
    {
        $id = $this->doc['unfix_invoice'];
        DB::table('tbl_invoice_details')->where('invoice_id', $id)->update(['vat_code_override' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        // as an override settled without the stones would have left it
        DB::table('tbl_invoice')->where('id', $id)->update(['totalmaking' => 2100]);
        $rate = (float) cfg('vat_rate', 0);

        TaxCodeStamper::stamp('invoice', $id);

        $this->assertEqualsWithDelta(2000 + 2000 * $rate / 100 + 400, (float) DB::table('tbl_invoice')->where('id', $id)->value('totalmaking'), 0.001);
    }

    /**
     * A header and its one line (the line carries the whole document), taxed, AED.
     */
    private function document(string $kind, int $type, string $date, int $party, float $subtotal, float $making, float $stones, float $vat, float $totalmaking): int
    {
        [$header, $lines, $key, $typeColumn, $taxColumn] = $kind === 'invoice'
            ? ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicetax']
            : ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', 'billtax'];

        $id = $this->row($header, [
            $typeColumn => $type, $taxColumn => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'subtotalmaking' => $making, 'totalmaking' => $totalmaking, 'vat' => $vat, 'roundoff' => 0,
            'total' => $subtotal + $vat, 'totalpweight' => 10, 'totalstoneweight' => $stones / 40, 'totalstonevalue' => $stones, 'branch' => $this->branch,
        ]);
        $this->row($lines, [
            $key => $id, 'item_id' => 0, 'quantity' => 1, 'gweight' => 12, 'pweight' => 10, 'totalmaking' => $making, 'subtotal' => $subtotal,
            'vat' => $vat, 'total' => $subtotal + $vat, 'stone_weight' => $stones / 40, 'stone_rate' => 40, 'stone_value' => $stones, 'branch' => $this->branch,
        ]);

        return $id;
    }

    private function build(): array
    {
        BalanceCache::flush();

        return app(TrialBalanceService::class)->build('2026-01-01', '2026-12-31', $this->branch);
    }

    /** @return array<string, float> label => signed amount (Debit positive) */
    private function lines(array $tb): array
    {
        $lines = [];
        foreach ($tb['rows'] as $row) {
            $lines[$row['label']] = ($row['debit'] ?? 0) - ($row['credit'] ?? 0);
        }
        ksort($lines);

        return $lines;
    }
}
