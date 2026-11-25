<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Models\User;
use App\Services\TradeReportMetal;
use App\Services\TradingProfitService;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the Profit & Loss Statement (TradingProfitService's ?int $metal, the Classic
 * /tradingprofitandloss and the Filament page): "All metals" is the report as before, money only; a
 * metal tab counts only that metal's part of every document; Gold-only data reads the same on Gold.
 *
 * A branch trading Gold and "TPM Silver", holding the guidance sheet (ej:seed-pnl-guidance --extras,
 * Gold only) on DATE and, on MIXED, a Fix invoice with a gold line (9 g pure, subtotal 1,000, making
 * 100) and a silver line (16 g, subtotal 260, making 180), a Fix bill with a gold line (9 g, 850,
 * making 50) and a silver line (16 g, 94, making 30), a silver sell fixing (10 g, 50.00) and a silver
 * metal exchange (4 g in, making 40; 5 g out, making 10).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/TradingProfitMetalTabsTest.php
 */
class TradingProfitMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 3;

    private const DATE = '2026-10-18';

    private const MIXED = '2026-10-19';

    private int $silver;

    private string $silverKey;

    /** @var array<string, int> */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->silver = $this->row('tbl_metal_type', ['name' => 'TPM Silver', 'rate' => 3.5]);
        $this->silverKey = 'metal-'.$this->silver;
        DB::table('tbl_branch_metal_type')->where('branch_id', self::BRANCH)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => self::BRANCH, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => self::BRANCH, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->artisan('ej:seed-pnl-guidance', [
            '--branch' => self::BRANCH,
            '--date' => self::DATE,
            '--fresh' => true,
            '--extras' => true,
        ])->assertSuccessful();

        $this->admin = User::where('role', 1)->firstOrFail();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'TPM-G-'.uniqid(), 'description' => 'Gold ring', 'karat' => '22', 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'TPM-S-'.uniqid(), 'description' => 'Silver bar', 'karat' => '925', 'metal_type_id' => $this->silver]),
        ];
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    private function service(): TradingProfitService
    {
        return app(TradingProfitService::class);
    }

    /** The mixed documents of MIXED (see the class comment). */
    private function seedMixed(): void
    {
        $invoice = $this->row('tbl_invoice', [
            'invoicetype' => 2, 'date' => self::MIXED, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH,
            'totalgweight' => 30, 'totalpweight' => 25, 'subtotalmaking' => 280, 'totalmaking' => 280, 'subtotal' => 1260, 'total' => 1260,
        ]);
        foreach ([['gold', 10, 9, 100, 1000], ['silver', 20, 16, 180, 260]] as [$item, $g, $p, $making, $subtotal]) {
            $this->row('tbl_invoice_details', [
                'invoice_id' => $invoice, 'item_id' => $this->item[$item], 'item_details_id' => 0, 'quantity' => 1, 'gweight' => $g, 'pweight' => $p,
                'totalmaking' => $making, 'subtotal' => $subtotal, 'total' => $subtotal, 'branch' => self::BRANCH,
            ]);
        }

        $bill = $this->row('tbl_bill', [
            'billtype' => 2, 'date' => self::MIXED, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH,
            'totalgweight' => 30, 'totalpweight' => 25, 'subtotalmaking' => 80, 'totalmaking' => 80, 'subtotal' => 944, 'total' => 944,
        ]);
        foreach ([['gold', 10, 9, 50, 850], ['silver', 20, 16, 30, 94]] as [$item, $g, $p, $making, $subtotal]) {
            $this->row('tbl_bill_details', [
                'bill_id' => $bill, 'item_id' => $this->item[$item], 'quantity' => 1, 'gweight' => $g, 'pweight' => $p,
                'totalmaking' => $making, 'subtotal' => $subtotal, 'total' => $subtotal, 'branch' => self::BRANCH,
            ]);
        }

        $this->row('tbl_fix_metal', [
            'type' => 1, 'date' => self::MIXED, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH,
            'pweight' => 10, 'amount' => 50, 'metal_type_id' => $this->silver,
        ]);

        $exchange = $this->row('tbl_exchange_metal', ['date' => self::MIXED, 'branch' => self::BRANCH]);
        foreach ([[2, 4, 40], [1, 5, 10]] as [$type, $p, $making]) {
            $this->row('tbl_exchange_metal_details', [
                'exchange_metal_id' => $exchange, 'item_id' => $this->item['silver'], 'item_details_id' => 0, 'type' => $type,
                'quantity' => 1, 'gweight' => $p, 'pweight' => $p, 'totalmaking' => $making, 'branch' => self::BRANCH,
            ]);
        }
    }

    /** The figures of a summary that are per metal (no overheads, no metal keys). */
    private function trading(array $pnl): array
    {
        unset($pnl['metal'], $pnl['metal_label'], $pnl['overheads_on_all'], $pnl['expenses'], $pnl['other_income'], $pnl['net_profit'], $pnl['net_profit_label']);

        return $pnl;
    }

    private function amount(float $value): string
    {
        return number_format($value, (int) cfg('amount_accuracy'));
    }

    // ------------------------------------------------------------------ the service

    public function test_on_gold_only_data_the_gold_tab_is_the_old_report_and_the_overheads_stay_on_all_metals(): void
    {
        $all = $this->service()->summary(self::DATE, self::DATE, self::BRANCH);
        $gold = $this->service()->summary(self::DATE, self::DATE, self::BRANCH, Metal::GOLD);
        $silver = $this->service()->summary(self::DATE, self::DATE, self::BRANCH, $this->silver);

        // the guidance sheet, as TradingProfitAndLossTest reads it (incl. the extras' revaluation and exchange)
        $this->assertNull($all['metal']);
        $this->assertFalse($all['overheads_on_all']);
        $this->assertEqualsWithDelta(155000.0, $all['sell']['totals']['total'], 1e-9);
        $this->assertEqualsWithDelta(4000.0, $all['expenses'], 1e-9);

        // Gold: every figure of the old report, row by row, grams included
        $this->assertEquals($this->trading($all), $this->trading($gold));
        $this->assertSame(Metal::GOLD, $gold['metal']);
        $this->assertSame('Gold', $gold['metal_label']);
        $this->assertNotEquals(0.0, $gold['revaluation']['making']);
        $this->assertNotEquals(0.0, $gold['metal_exchange']['making']);

        // expenses and other income belong to no metal
        $this->assertTrue($gold['overheads_on_all']);
        $this->assertSame(0.0, $gold['expenses']);
        $this->assertSame(0.0, $gold['other_income']);
        $this->assertEqualsWithDelta($all['net_profit'] + $all['expenses'] - $all['other_income'], $gold['net_profit'], 1e-9);
        // a metal's bottom line has no overheads: it is not a net profit
        $this->assertSame('Net Profit', $all['net_profit_label']);
        $this->assertSame('Profit before expenses', $gold['net_profit_label']);
        $this->assertSame('Profit before expenses', $silver['net_profit_label']);

        // nothing of it is silver
        $this->assertSame(0.0, $silver['sell']['totals']['total']);
        $this->assertSame(0.0, $silver['buy']['totals']['total']);
        $this->assertSame(0, $silver['revaluation']['documents']);
        $this->assertSame(0, $silver['metal_exchange']['documents']);
        $this->assertSame('TPM Silver', $silver['metal_label']);
    }

    public function test_a_mixed_invoice_and_bill_split_by_metal_and_the_metals_add_up_to_all(): void
    {
        $this->seedMixed();

        $all = $this->service()->summary(self::MIXED, self::MIXED, self::BRANCH);
        $gold = $this->service()->summary(self::MIXED, self::MIXED, self::BRANCH, Metal::GOLD);
        $silver = $this->service()->summary(self::MIXED, self::MIXED, self::BRANCH, $this->silver);

        // silver: its own lines only — 16 g at 260 − 180 = 80 metal + 180 making; the fixing; the bill line priced 94 − 30
        $sales = $silver['sell']['rows'][0];
        $this->assertSame(['Sales', 'Fix', 1], [$sales['label'], $sales['type'], $sales['documents']]);
        $this->assertEqualsWithDelta(16.0, $sales['pure'], 1e-9);
        $this->assertEqualsWithDelta(80.0, $sales['gold'], 1e-9);
        $this->assertEqualsWithDelta(180.0, $sales['making'], 1e-9);
        $this->assertEqualsWithDelta(10.0, $silver['sell']['rows'][4]['pure'], 1e-9);
        $this->assertEqualsWithDelta(50.0, $silver['sell']['rows'][4]['gold'], 1e-9);
        $this->assertEqualsWithDelta(26.0, $silver['sell']['totals']['pure'], 1e-9);
        $this->assertEqualsWithDelta(310.0, $silver['sell']['totals']['total'], 1e-9);

        // the buy side stays priced metal only: the silver Fix line at its price, its making left out
        $purchase = $silver['buy']['rows'][0];
        $this->assertEqualsWithDelta(16.0, $purchase['pure'], 1e-9);
        $this->assertEqualsWithDelta(64.0, $purchase['gold'], 1e-9);
        $this->assertSame(0.0, $purchase['making']);
        $this->assertEqualsWithDelta(64.0, $silver['buy']['totals']['total'], 1e-9);
        $this->assertEqualsWithDelta(246.0, $silver['gross_profit'], 1e-9);
        $this->assertEqualsWithDelta(['sales' => 26.0, 'purchase' => 16.0], [
            'sales' => $silver['gold_summary']['sales']['pure'], 'purchase' => $silver['gold_summary']['purchase']['pure'],
        ], 1e-9);

        // the exchange is silver's: 4 g in − 5 g out, making 40 − 10
        $this->assertEqualsWithDelta(-1.0, $silver['metal_exchange']['pure'], 1e-9);
        $this->assertEqualsWithDelta(30.0, $silver['metal_exchange']['making'], 1e-9);
        $this->assertSame(0, $gold['metal_exchange']['documents']);

        // gold: the gold lines, no silver fixing
        $this->assertEqualsWithDelta(9.0, $gold['sell']['rows'][0]['pure'], 1e-9);
        $this->assertEqualsWithDelta(900.0, $gold['sell']['rows'][0]['gold'], 1e-9);
        $this->assertEqualsWithDelta(100.0, $gold['sell']['rows'][0]['making'], 1e-9);
        $this->assertSame(0, $gold['sell']['rows'][4]['documents']);
        $this->assertEqualsWithDelta(800.0, $gold['buy']['totals']['total'], 1e-9);

        // the two tabs add up to All metals on every money figure and on the grams
        foreach (['sell', 'buy'] as $side) {
            foreach (['pure', 'gold', 'making', 'making_cost', 'total'] as $figure) {
                $this->assertEqualsWithDelta($all[$side]['totals'][$figure], $gold[$side]['totals'][$figure] + $silver[$side]['totals'][$figure], 1e-9, "{$side} {$figure}");
            }
        }
        $this->assertEqualsWithDelta($all['gross_profit'], $gold['gross_profit'] + $silver['gross_profit'], 1e-9);
        $this->assertEqualsWithDelta($all['metal_exchange']['making'], $gold['metal_exchange']['making'] + $silver['metal_exchange']['making'], 1e-9);
    }

    public function test_gold_takes_the_header_less_the_other_metals_lines(): void
    {
        $this->seedMixed();

        // an invoice whose header carries 3 g and 30.00 no line does: it stays on Gold
        $invoice = $this->row('tbl_invoice', [
            'invoicetype' => 2, 'date' => self::MIXED, 'currency' => 1, 'exchangerate' => 1, 'branch' => self::BRANCH,
            'totalpweight' => 5, 'subtotalmaking' => 20, 'subtotal' => 60,
        ]);
        $this->row('tbl_invoice_details', [
            'invoice_id' => $invoice, 'item_id' => $this->item['silver'], 'item_details_id' => 0, 'quantity' => 1, 'gweight' => 2, 'pweight' => 2,
            'totalmaking' => 20, 'subtotal' => 30, 'total' => 30, 'branch' => self::BRANCH,
        ]);

        $gold = $this->service()->summary(self::MIXED, self::MIXED, self::BRANCH, Metal::GOLD)['sell']['rows'][0];
        $silver = $this->service()->summary(self::MIXED, self::MIXED, self::BRANCH, $this->silver)['sell']['rows'][0];

        $this->assertSame(2, $gold['documents']);
        $this->assertEqualsWithDelta(9.0 + 3.0, $gold['pure'], 1e-9);
        $this->assertEqualsWithDelta(900.0 + 30.0, $gold['gold'], 1e-9);
        $this->assertEqualsWithDelta(16.0 + 2.0, $silver['pure'], 1e-9);
        $this->assertEqualsWithDelta(80.0 + 10.0, $silver['gold'], 1e-9);
    }

    // ------------------------------------------------------------------ the pages

    public function test_the_classic_page_has_the_metal_tabs_and_names_the_metal(): void
    {
        $this->seedMixed();
        $url = '/tradingprofitandloss?period=custom&fromdate=19/10/2026&todate=19/10/2026&branch='.self::BRANCH;

        // All metals: money only, "Metal Price" / "Metal Summary", the old money (gold 900 + silver 80 + fixing 50 …)
        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertSee('All metals')
            ->assertSee('metal='.$this->silverKey, false)
            ->assertSee('Metal Price')
            ->assertSee('Metal Summary')
            ->assertSee($this->amount(1030))
            ->assertDontSee('Pure Amount')
            ->assertDontSee('Gold Price')
            ->assertDontSee('Gold Summary')
            ->assertDontSee('Total Pure Fix');

        $this->actingAs($this->admin)->get($url.'&metal='.$this->silverKey)->assertOk()
            ->assertSee('Profit &amp; Loss Statement — TPM Silver', false)
            ->assertSee('TPM Silver Price')
            ->assertSee('TPM Silver Summary')
            ->assertSee('Pure Amount')
            ->assertSee('Total Pure Fix')
            ->assertSee($this->amount(310))
            ->assertSee(TradeReportMetal::NOTE)
            ->assertSee('on All metals')
            ->assertDontSee('Metal Price');

        $this->actingAs($this->admin)->get($url.'&metal=gold')->assertOk()
            ->assertSee('Profit &amp; Loss Statement — Gold', false)
            ->assertSee('Gold Price')
            ->assertSee('Gold Summary')
            ->assertSee($this->amount(1000));
    }

    public function test_the_filament_page_has_the_metal_tabs_and_names_the_metal(): void
    {
        $this->seedMixed();
        $filters = ['period' => 'custom', 'fromdate' => self::MIXED, 'todate' => self::MIXED, 'branch' => self::BRANCH];

        $all = Livewire::actingAs($this->admin)
            ->test(TradingProfitAndLoss::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('All metals')
            ->assertSee('TPM Silver')
            ->assertSee('Metal Price')
            ->assertSee('Metal Summary')
            ->assertSee($this->amount(1030))
            ->assertDontSee('Pure Amount')
            ->assertDontSee('Gold Price')
            ->assertDontSee('Total Pure Fix');
        $this->assertNull($all->instance()->reportMetal());
        $this->assertSame('Profit & Loss Statement', $all->instance()->getTitle());

        $silver = Livewire::actingAs($this->admin)
            ->test(TradingProfitAndLoss::class, ['filters' => $filters, 'metal' => $this->silverKey])
            ->assertOk()
            ->assertSee('TPM Silver Price')
            ->assertSee('TPM Silver Summary')
            ->assertSee('Pure Amount')
            ->assertSee($this->amount(310))
            ->assertSee(TradeReportMetal::NOTE)
            ->assertSee('on All metals');
        $this->assertSame($this->silver, $silver->instance()->reportMetal());
        $this->assertSame('Profit & Loss Statement — TPM Silver', $silver->instance()->getTitle());
        $this->assertStringContainsString('metal='.$this->silverKey, $silver->instance()->printUrl());

        Livewire::actingAs($this->admin)
            ->test(TradingProfitAndLoss::class, ['filters' => $filters, 'metal' => 'gold'])
            ->assertOk()
            ->assertSee('Gold Price')
            ->assertSee('Gold Summary')
            ->assertSee($this->amount(1000));
    }

    public function test_a_branch_of_one_metal_has_no_tabs_and_reads_as_before(): void
    {
        DB::table('tbl_branch_metal_type')->where('branch_id', self::BRANCH)->where('metal_type_id', $this->silver)->delete();
        Metal::flush();

        $url = '/tradingprofitandloss?period=custom&fromdate=18/10/2026&todate=18/10/2026&branch='.self::BRANCH;

        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertDontSee('All metals')
            ->assertSee('Gold Price')
            ->assertSee('Gold Summary')
            ->assertSee('Pure Amount')
            ->assertSee('4,000.00');

        Livewire::actingAs($this->admin)
            ->test(TradingProfitAndLoss::class, ['filters' => ['period' => 'custom', 'fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH]])
            ->assertOk()
            ->assertDontSee('All metals')
            ->assertSee('Gold Price')
            ->assertSee('Gold Summary')
            ->assertSee('4,000.00');
    }
}
