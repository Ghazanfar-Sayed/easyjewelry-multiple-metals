<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\FixingReport;
use App\Filament\Pages\Reports\StockAging;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Services\MetalRates;
use App\Support\BalanceCache;
use App\Support\Metal;
use App\Support\MetalTabs;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the reports (App\Support\MetalTabs, the Classic partial partials.metal-tabs and the
 * Filament trait Support\HasMetalTabs), the one valuation of a metal (Metal::value()) and the two
 * reports that pilot them, Fixing Report and Stock Aging, on both UIs.
 *
 * Two branches of their own: one trading Gold only, one trading Gold and "MRT Silver" (rate 3.5 per
 * pure gram); "MRT Platinum" is a metal neither trades. On the mixed branch: a gold and a silver
 * stand-alone fixing, the one fixing raised (before fixings were per metal) from a bill holding 30 g
 * of gold worth 4,500 and 70 g of silver worth 500 (stored as Gold, split like the bill anyway: weight
 * by weight, amount by metal value), and one available barcode of each metal. The admin acts with the
 * mixed branch as his own, so the reports show that branch only.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalReportTabsTest.php
 */
class MetalReportTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $goldBranch;

    private int $mixedBranch;

    private int $silver;

    private int $platinum;

    /** @var array<string, int> item ids: gold, silver */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MRT Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'MRT Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MRT Silver', 'rate' => 3.5]);
        $this->platinum = $this->row('tbl_metal_type', ['name' => 'MRT Platinum', 'rate' => 100]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'MRT-GOLD', 'description' => 'MRT gold ring', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'MRT-SILVER', 'description' => 'MRT silver ring', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 1, 'metal_type_id' => $this->silver]),
        ];

        $party = $this->row('tbl_party', ['party_name' => 'MRT Party', 'contact_number' => 'MRT-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->mixedBranch]);

        // a bill of 30 g gold worth 4,500 + 70 g silver worth 500 (subtotal - making), and the one
        // fixing raised from it before fixings were per metal (App\Support\DocumentFixing)
        $bill = $this->row('tbl_bill', ['billtype' => 1, 'date' => '2026-03-01', 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 100, 'branch' => $this->mixedBranch]);
        foreach (['gold' => [30, 4600], 'silver' => [70, 600]] as $item => [$pweight, $subtotal]) {
            $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $this->item[$item], 'pweight' => $pweight, 'gweight' => $pweight, 'subtotal' => $subtotal, 'totalmaking' => 100, 'branch' => $this->mixedBranch]);
        }

        $fixing = fn (string $ref, int $type, float $pweight, float $amount, int $metal, int $billId = 0) => $this->row('tbl_fix_metal', [
            'fixingrefnumber' => $ref, 'type' => $type, 'date' => '2026-03-02', 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'pweight' => $pweight, 'amount' => $amount, 'metal_type_id' => $metal, 'bill_id' => $billId, 'branch' => $this->mixedBranch,
        ]);
        $fixing('MRT-FIX-G', 0, 10, 1000, Metal::GOLD);
        $fixing('MRT-FIX-S', 1, 500, 200, $this->silver);
        $fixing('MRT-FIX-MIX', 0, 100, 5000, Metal::GOLD, $bill);

        foreach (['gold' => 'MRT-BC-G', 'silver' => 'MRT-BC-S'] as $item => $barcode) {
            $this->row('tbl_item_barcode', ['barcode' => $barcode, 'item_id' => $this->item[$item], 'gweight' => 12, 'pweight' => 11, 'available' => 0, 'layaway' => 0, 'in_type' => 4, 'in_ref_id' => 0, 'branch' => $this->mixedBranch]);
        }

        // the admin, seeing the mixed branch only (not saved)
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->mixedBranch;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        // MetalRates keeps the rates of the rolled back rows for the request
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    // ------------------------------------------------------------------ MetalTabs

    public function test_a_branch_with_one_metal_has_no_tab_bar(): void
    {
        foreach ([false, true] as $withAll) {
            $tabs = MetalTabs::make($this->goldBranch, 'metal-'.$this->silver, $withAll);

            // no "All metals" either: the one metal is the whole report
            $this->assertSame(['gold'], array_keys($tabs->tabs));
            $this->assertFalse($tabs->show());
            $this->assertSame('gold', $tabs->current);
            $this->assertSame(Metal::GOLD, $tabs->metal());
            $this->assertNull($tabs->label());
            $this->assertSame('Fixing Report', $tabs->title('Fixing Report'));
        }
    }

    public function test_a_branch_with_gold_and_silver_has_a_tab_for_each(): void
    {
        $tabs = MetalTabs::make($this->mixedBranch, 'metal-'.$this->silver);

        $this->assertSame(['gold' => ['Gold', Metal::GOLD], 'metal-'.$this->silver => ['MRT Silver', $this->silver]], $tabs->tabs);
        $this->assertTrue($tabs->show());
        $this->assertSame($this->silver, $tabs->metal());
        $this->assertSame('Fixing Report — MRT Silver', $tabs->title('Fixing Report'));

        // every metal for a user of all branches, the one no branch trades included
        $this->assertArrayHasKey('metal-'.$this->platinum, MetalTabs::tabs('branch'));
        $this->assertArrayHasKey('metal-'.$this->platinum, MetalTabs::tabs(0));

        // the Trial Balance's sheet keys are the same
        $this->assertSame(array_keys($tabs->tabs), array_values(array_diff(array_keys(MetalLedgerService::sheets($this->mixedBranch)), ['currency'])));
    }

    public function test_all_metals_is_a_tab_only_when_asked_for(): void
    {
        $money = MetalTabs::make($this->mixedBranch, null, true);

        $this->assertSame([MetalTabs::ALL, 'gold', 'metal-'.$this->silver], array_keys($money->tabs));
        // the default of a money report is "All metals": every metal, no gram figures
        $this->assertSame(MetalTabs::ALL, $money->current);
        $this->assertTrue($money->isAll());
        $this->assertNull($money->metal());
        $this->assertSame('Sales Report', $money->title('Sales Report'));

        // a gram report opens on Gold
        $grams = MetalTabs::make($this->mixedBranch);
        $this->assertNotContains(MetalTabs::ALL, array_keys($grams->tabs));
        $this->assertSame('gold', $grams->current);
        $this->assertFalse($grams->isAll());
    }

    public function test_an_unknown_tab_is_the_default_one(): void
    {
        foreach (['metal-999999', 'bogus', '', null, ['gold'], 'all', 'metal-'.$this->platinum] as $value) {
            // "all" on a gram report, and a metal the branch does not trade, are no tabs either
            $this->assertSame('gold', MetalTabs::make($this->mixedBranch, $value)->current, json_encode($value));
        }

        $this->assertSame(MetalTabs::ALL, MetalTabs::make($this->mixedBranch, 'metal-'.$this->platinum, true)->current);
        $this->assertSame($this->silver, MetalTabs::metalOfKey('metal-'.$this->silver));
        $this->assertSame(Metal::GOLD, MetalTabs::metalOfKey('gold'));
        $this->assertNull(MetalTabs::metalOfKey('all'));
        $this->assertNull(MetalTabs::metalOfKey('metal-999999'));
    }

    // ------------------------------------------------------------------ queries and valuation

    public function test_rows_are_limited_to_one_metal(): void
    {
        $fixings = fn (?int $metal) => Metal::whereMetal(DB::table('tbl_fix_metal')->where('branch', $this->mixedBranch), $metal)
            ->orderBy('fixingrefnumber')->pluck('fixingrefnumber')->all();

        // by the stored column (the mixed bill's fixing is stored as Gold)
        $this->assertSame(['MRT-FIX-G', 'MRT-FIX-MIX'], $fixings(Metal::GOLD));
        $this->assertSame(['MRT-FIX-S'], $fixings($this->silver));
        $this->assertSame(['MRT-FIX-G', 'MRT-FIX-MIX', 'MRT-FIX-S'], $fixings(null));

        $barcodes = fn (?int $metal) => Metal::whereItemMetal(DB::table('tbl_item_barcode')->where('branch', $this->mixedBranch), $metal)
            ->orderBy('barcode')->pluck('barcode')->all();

        $this->assertSame(['MRT-BC-G'], $barcodes(Metal::GOLD));
        $this->assertSame(['MRT-BC-S'], $barcodes($this->silver));
        $this->assertSame([], $barcodes($this->platinum));
        $this->assertSame(['MRT-BC-G', 'MRT-BC-S'], $barcodes(null));
    }

    public function test_each_metal_is_valued_at_its_own_rate(): void
    {
        MetalRates::set('22', 300);
        // a gold karat rate that happens to share the silver item's fineness is never silver's rate
        MetalRates::set('925', 999);

        // Gold: gross grams × the karat rate
        $this->assertEqualsWithDelta(12 * 300, Metal::value(Metal::GOLD, 12, 11, '22'), 1e-9);
        $this->assertEqualsWithDelta(12 * 300, Metal::valueOfItem($this->item['gold'], 12, 11), 1e-9);
        // Silver: pure grams × its own rate, whatever the karat
        $this->assertEqualsWithDelta(11 * 3.5, Metal::value($this->silver, 12, 11, '925'), 1e-9);
        $this->assertEqualsWithDelta(11 * 3.5, Metal::valueOfItem($this->item['silver'], 12, 11), 1e-9);
        // a karat without a rate, and a metal without one, are worth 0
        $this->assertSame(0.0, Metal::value(Metal::GOLD, 12, 11, '14'));
        DB::table('tbl_metal_type')->where('id', $this->silver)->update(['rate' => 0]);
        Metal::flush();
        $this->assertSame(0.0, Metal::value($this->silver, 12, 11));
    }

    // ------------------------------------------------------------------ Fixing Report

    public function test_the_classic_fixing_report_has_a_tab_per_metal(): void
    {
        $w = fn (float $v) => number_format($v, (int) cfg('weight_accuracy'));
        $a = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));

        $this->actingAs($this->admin)
            ->get('/fixingreport?fromdate=01/03/2026&todate=31/03/2026')
            ->assertOk()
            ->assertSee('Fixing Report — Gold')
            ->assertSee('metal-tabs', false)
            ->assertSee('metal=metal-'.$this->silver, false)
            // the dates stay on the tab links
            ->assertSee('fromdate=01%2F03%2F2026', false)
            ->assertSee('MRT-FIX-G')
            // 30 of the bill's 100 g are gold, and 4,500 of its 5,000 metal value
            ->assertSee('MRT-FIX-MIX')
            ->assertSee($w(30).' <b>g</b>', false)
            ->assertSee($a(4500), false)
            ->assertDontSee('MRT-FIX-S')
            // buy 10 + 30 g for 1,000 + 4,500
            ->assertSee($w(40).'  <b>g</b>', false)
            ->assertSee($a(5500), false);

        $this->actingAs($this->admin)
            ->get('/fixingreport?fromdate=01/03/2026&todate=31/03/2026&metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Fixing Report — MRT Silver')
            ->assertSee('MRT-FIX-S')
            ->assertSee('MRT-FIX-MIX')
            ->assertDontSee('MRT-FIX-G')
            ->assertSee($w(70).' <b>g</b>', false)
            // the silver's own 500, never 70 % of a gold-priced amount
            ->assertSee($a(500), false)
            ->assertDontSee($a(3500), false)
            // remaining = buy 70 − sell 500
            ->assertSee($w(-430).'  <b>g</b>', false);
    }

    public function test_the_classic_fixing_report_of_a_one_metal_branch_has_no_tabs(): void
    {
        $this->admin->branch = $this->goldBranch;

        $this->actingAs($this->admin)
            ->get('/fixingreport')
            ->assertOk()
            ->assertDontSee('metal-tabs', false)
            ->assertDontSee('Fixing Report — Gold')
            ->assertDontSee('MRT-FIX-G');
    }

    public function test_the_filament_fixing_report_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $gold = Livewire::actingAs($this->admin)
            ->test(FixingReport::class, ['filters' => ['fromdate' => '2026-03-01', 'todate' => '2026-03-31']])
            ->assertSee('Fixing Report — Gold')
            ->assertSee('MRT-FIX-G')
            ->assertSee('MRT-FIX-MIX')
            ->assertDontSee('MRT-FIX-S')
            // the tabs are links that keep the filters
            ->assertSee('metal=metal-'.$this->silver, false)
            ->assertSee('filters%5Bfromdate%5D=2026-03-01', false);

        $report = $gold->instance()->report();
        $this->assertSame(['MRT-FIX-G', 'MRT-FIX-MIX'], array_column($report['rows'], 'ref'));
        $this->assertStringStartsWith(number_format(40, (int) cfg('weight_accuracy')).' ', $report['totals']['buypweight']);
        $this->assertStringStartsWith(number_format(5500, (int) cfg('amount_accuracy')).' ', $report['totals']['buyamount']);

        $silver = Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(FixingReport::class, ['filters' => ['fromdate' => '2026-03-01', 'todate' => '2026-03-31']])
            ->assertSet('metal', 'metal-'.$this->silver)
            ->assertSee('Fixing Report — MRT Silver')
            ->assertSee('MRT-FIX-S')
            ->assertDontSee('MRT-FIX-G');

        $report = $silver->instance()->report();
        $this->assertSame(['MRT-FIX-S', 'MRT-FIX-MIX'], array_column($report['rows'], 'ref'));
        $this->assertStringStartsWith(number_format(70, (int) cfg('weight_accuracy')).' ', $report['totals']['buypweight']);
        $this->assertStringStartsWith(number_format(500, (int) cfg('amount_accuracy')).' ', $report['totals']['buyamount']);
        $this->assertStringStartsWith(number_format(-430, (int) cfg('weight_accuracy')).' ', $report['totals']['remainingpweight']);
        // Print stays on the open tab, the export file is named after it
        $this->assertStringContainsString('metal=metal-'.$this->silver, $silver->instance()->printUrl());
        $this->assertSame('Fixing Report — MRT Silver', $silver->instance()->getTitle());
    }

    /** Rate (Ounce) column (2026-12-05): on the Gold tab only, other metals are priced per gram. */
    public function test_the_fixing_report_shows_the_ounce_rate_on_the_gold_tab_in_both_uis(): void
    {
        DB::table('tbl_fix_metal')->where('fixingrefnumber', 'MRT-FIX-G')->update(['metalozrate' => 2650.25]);
        $oz = number_format(2650.25, \App\Filament\Support\TransactionMath::exchangeRateAccuracy());
        $range = 'fromdate=01/03/2026&todate=31/03/2026';

        $this->actingAs($this->admin)->get('/fixingreport?'.$range)
            ->assertOk()->assertSee('<th>Rate (Ounce)</th>', false)->assertSee($oz.' <b>$</b>', false);
        // (global modals carry the words "Rate (Ounce)" too: check the column header)
        $this->actingAs($this->admin)->get('/fixingreport?'.$range.'&metal=metal-'.$this->silver)
            ->assertOk()->assertDontSee('<th>Rate (Ounce)</th>', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['filters' => ['fromdate' => '2026-03-01', 'todate' => '2026-03-31']];

        $gold = Livewire::actingAs($this->admin)->test(FixingReport::class, $filters)->assertSee('Rate (Ounce)');
        $row = collect($gold->instance()->report()['rows'])->firstWhere('ref', 'MRT-FIX-G');
        $this->assertSame($oz.' <b>$</b>', $row['ozrate']);

        Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(FixingReport::class, $filters)
            ->assertSee('MRT-FIX-S')
            ->assertDontSee('Rate (Ounce)');
    }

    // ------------------------------------------------------------------ Stock Aging

    public function test_the_classic_stock_aging_has_a_tab_per_metal(): void
    {
        $gold = $this->actingAs($this->admin)
            ->get('/stockaging')
            ->assertOk()
            ->assertSee('Stock Aging — Gold')
            ->assertSee('metal=metal-'.$this->silver, false);
        // the layout's modals list every barcode: only the report table counts
        $this->assertStringContainsString('MRT-BC-G', $this->reportTable($gold->getContent()));
        $this->assertStringNotContainsString('MRT-BC-S', $this->reportTable($gold->getContent()));

        $silver = $this->actingAs($this->admin)
            ->get('/stockaging?metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Stock Aging — MRT Silver');
        $this->assertStringContainsString('MRT-BC-S', $this->reportTable($silver->getContent()));
        $this->assertStringContainsString('MRT-SILVER', $this->reportTable($silver->getContent()));
        $this->assertStringNotContainsString('MRT-BC-G', $this->reportTable($silver->getContent()));
    }

    public function test_the_filament_stock_aging_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)
            ->test(StockAging::class)
            ->assertSee('Stock Aging — Gold')
            ->assertSee('MRT-BC-G')
            ->assertDontSee('MRT-BC-S')
            ->assertSee('metal=metal-'.$this->silver, false);

        $silver = Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(StockAging::class)
            ->assertSee('Stock Aging — MRT Silver')
            ->assertSee('MRT-BC-S')
            ->assertDontSee('MRT-BC-G');

        $this->assertSame(['MRT-BC-S'], array_column($silver->instance()->rows(), 'barcode'));
        $this->assertStringContainsString('metal=metal-'.$this->silver, $silver->instance()->printUrl());

        // a branch trading Gold only: no tab bar, its gold barcodes only
        $this->admin->branch = $this->goldBranch;
        Livewire::actingAs($this->admin)
            ->test(StockAging::class)
            ->assertSee('Stock Aging')
            ->assertDontSee('Stock Aging — Gold')
            ->assertDontSee('MRT-BC-G');
    }

    // ------------------------------------------------------------------ helpers

    /** The report's own table (id="table") of a Classic page, without the layout's modals. */
    private function reportTable(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
