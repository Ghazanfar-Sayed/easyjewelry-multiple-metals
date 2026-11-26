<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\StockLedger;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\StockLedgerService;
use App\Support\Fifo\MarketRate;
use App\Support\Metal;
use App\Support\MetalTabs;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the Stock Ledger (App\Services\StockLedgerService, classic /stockledger and the
 * Filament Reports\StockLedger): All metals (quantities and values only) | Gold | MRT Silver, each item
 * valued at the rate of its own metal.
 *
 * A branch of its own trading Gold and "SLM Silver" (rate 3.5 per pure gram), with:
 *  - a gold piece bought on a priced bill (9 g pure for 2,700 + making 300 = 3,000; the bill's gold
 *    rate 2,400 also gives MarketRate a gold rate to fall back on);
 *  - a gold piece and a silver piece from a Metal Opening (no price: deemed);
 *  - a non-barcoded silver item from the same opening (FIFO, no price: deemed).
 * The admin acts with that branch as his own.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/StockLedgerMetalTabsTest.php
 */
class StockLedgerMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $silver;

    /** @var array<string, int> item ids: gold, goldOpening, silver, silverLoose */
    private array $item = [];

    /** @var array<string, string> barcodes: gold, goldOpening, silver */
    private array $code = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->branch = $this->row('tbl_branch', ['name' => 'SLM Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'SLM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $item = fn (string $code, string $karat, float $purity, int $barcodeable, int $metal) => $this->row('tbl_item', [
            'item_code' => $code.'-'.uniqid(), 'description' => $code, 'karat' => $karat, 'standard_purity' => $purity,
            'actual_purity' => $purity, 'barcodeable' => $barcodeable, 'taxable' => 1, 'metal_type_id' => $metal,
        ]);
        $this->item = [
            'gold' => $item('SLM-GOLD', '22', 0.9, 1, Metal::GOLD),
            'goldOpening' => $item('SLM-GOLD-OP', '21', 0.875, 1, Metal::GOLD),
            'silver' => $item('SLM-SILVER', '925', 0.925, 1, $this->silver),
            'silverLoose' => $item('SLM-SILVER-NB', '999', 0.999, 2, $this->silver),
        ];
        $this->code = ['gold' => 'SLMG'.random_int(100000, 999999), 'goldOpening' => 'SLMO'.random_int(100000, 999999), 'silver' => 'SLMS'.random_int(100000, 999999)];

        $this->admin = User::where('role', 1)->firstOrFail();
        $party = (int) DB::table('tbl_party')->min('id');

        // the gold piece: a Fix bill (priced, billtype 2) at a gold rate of 2,400
        $bill = $this->row('tbl_bill', [
            'billtype' => 2, 'billrefnumber' => 'SLM-BILL-'.uniqid(), 'metalozrate' => 2400, 'exchangerate' => 1,
            'date' => '2025-02-05', 'party' => $party, 'currency' => 1, 'branch' => $this->branch, 'creator' => $this->admin->userid,
        ]);
        $line = $this->row('tbl_bill_details', [
            'bill_id' => $bill, 'item_id' => $this->item['gold'], 'description' => 'Ring', 'purity' => 0.9, 'quantity' => 1,
            'gweight' => 10, 'pweight' => 9, 'unitmaking' => 30, 'totalmaking' => 300, 'subtotal' => 3000, 'branch' => $this->branch,
        ]);
        $this->piece('gold', ['in_type' => 1, 'in_ref_id' => $bill, 'in_ref_details_id' => $line]);

        // the Metal Opening: a gold piece, a silver piece and 100 g pure of loose silver, no prices
        $opening = $this->row('tbl_opening', ['date' => '2025-01-10', 'branch' => $this->branch, 'creator' => $this->admin->userid]);
        $this->piece('goldOpening', ['in_type' => 4, 'in_ref_id' => $opening]);
        $this->piece('silver', ['in_type' => 4, 'in_ref_id' => $opening, 'gweight' => 12, 'pweight' => 11, 'unitmaking' => 2]);
        $this->row('tbl_opening_details', [
            'opening_id' => $opening, 'item_id' => $this->item['silverLoose'], 'description' => 'Silver grain', 'purity' => 0.999,
            'quantity' => 0, 'gweight' => 100.1, 'pweight' => 100, 'branch' => $this->branch,
        ]);

        // the admin, seeing that branch only (not saved)
        $this->admin->branch = $this->branch;
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    private function piece(string $which, array $values): void
    {
        $this->row('tbl_item_barcode', array_merge([
            'item_id' => $this->item[$which], 'barcode' => $this->code[$which], 'description' => 'Ring', 'purity' => 0.9,
            'gweight' => 10, 'gweighttag' => 10, 'pweight' => 9, 'unitmaking' => 30, 'branch' => $this->branch,
            'layaway' => 0, 'available' => 0, 'out_type' => 0,
        ], $values));
    }

    private function summary(?int $metal, array $options = []): array
    {
        return (new StockLedgerService)->summary(null, null, $this->branch, $options + ['metal' => $metal]);
    }

    /** @return array<string, array<string, mixed>> the rows of a summary by key */
    private function rows(array $summary): array
    {
        return array_column($summary['rows'], null, 'key');
    }

    // ------------------------------------------------------------------ service

    public function test_the_tabs_are_all_metals_then_each_metal_of_the_branch(): void
    {
        $tabs = MetalTabs::make($this->branch, null, true);

        $this->assertSame(['all', 'gold', 'metal-'.$this->silver], array_keys($tabs->tabs));
        $this->assertTrue($tabs->isAll());
        $this->assertSame('Stock Ledger', $tabs->title('Stock Ledger'));
        $this->assertSame('Stock Ledger — SLM Silver', MetalTabs::make($this->branch, 'metal-'.$this->silver, true)->title('Stock Ledger'));
    }

    public function test_the_gold_tab_is_the_old_report_of_the_gold_items(): void
    {
        $all = $this->summary(null);
        $gold = $this->summary(Metal::GOLD);
        $goldItems = [$this->item['gold'], $this->item['goldOpening']];

        // the same rows, values included, as the report of every metal, for the gold items only
        $expected = array_values(array_filter($all['rows'], fn (array $row) => in_array($row['item_id'], $goldItems, true)));
        $this->assertNotEmpty($expected);
        $this->assertEquals($expected, $gold['rows']);
        $this->assertSame(['b:'.$this->code['gold'], 'b:'.$this->code['goldOpening']], array_keys($this->rows($gold)));

        // valued exactly as before the metal types: the bill's own cost, else the gold rate of the date
        $rows = $this->rows($gold);
        $this->assertEqualsWithDelta(3000, $rows['b:'.$this->code['gold']]['closing']['value'], 0.001);
        $perGram = (new MarketRate)->perGram('2025-01-10');
        $this->assertGreaterThan(0, $perGram);
        $this->assertTrue($rows['b:'.$this->code['goldOpening']]['deemed']);
        $this->assertEqualsWithDelta(300 + 9 * $perGram, $rows['b:'.$this->code['goldOpening']]['closing']['value'], 0.001);

        // the gold totals: the gold rows only
        $this->assertEqualsWithDelta(3000 + 300 + 9 * $perGram, $gold['totals']['all']['closing']['value'], 0.001);
        $this->assertEqualsWithDelta(18, $gold['totals']['all']['closing']['pweight'], 0.0001);
        $this->assertEqualsWithDelta(2, $gold['totals']['barcoded']['closing']['qty'], 0.0001);
        $this->assertEqualsWithDelta(0, $gold['totals']['nonbarcoded']['closing']['value'], 0.0001);
    }

    public function test_the_silver_tab_holds_the_silver_items_valued_at_the_metal_types_rate(): void
    {
        $silver = $this->summary($this->silver);
        $rows = $this->rows($silver);

        $this->assertSame(['b:'.$this->code['silver'], 'i:'.$this->item['silverLoose']], array_keys($rows));

        // the piece: making 2 x 12 g + 11 g pure x 3.5 (Metal::rate(), not the gold rate)
        $piece = $rows['b:'.$this->code['silver']];
        $this->assertTrue($piece['deemed']);
        $this->assertEqualsWithDelta(24 + 11 * 3.5, $piece['closing']['value'], 0.001);

        // the loose silver (FIFO, nothing on hand): 100 g pure x 3.5
        $loose = $rows['i:'.$this->item['silverLoose']];
        $this->assertTrue($loose['deemed']);
        $this->assertEqualsWithDelta(350, $loose['closing']['value'], 0.001);

        // the totals are silver only
        $this->assertEqualsWithDelta(111, $silver['totals']['all']['closing']['pweight'], 0.0001);
        $this->assertEqualsWithDelta(24 + 38.5 + 350, $silver['totals']['all']['closing']['value'], 0.001);

        // the karat filter works inside the tab; a gold karat finds nothing there
        $this->assertCount(1, $this->summary($this->silver, ['karat' => '925'])['rows']);
        $this->assertCount(0, $this->summary($this->silver, ['karat' => '22'])['rows']);

        // the stock check of the tab only looks at the silver items
        $this->assertSame(2, (new StockLedgerService)->stockCheck($this->branch, ['metal' => $this->silver])['checked']);
    }

    public function test_a_new_metal_types_rate_revalues_the_deemed_silver(): void
    {
        DB::table('tbl_metal_type')->where('id', $this->silver)->update(['rate' => 5]);
        Metal::flush();

        $rows = $this->rows($this->summary($this->silver));

        $this->assertEqualsWithDelta(24 + 11 * 5, $rows['b:'.$this->code['silver']]['closing']['value'], 0.001);
        $this->assertEqualsWithDelta(500, $rows['i:'.$this->item['silverLoose']]['closing']['value'], 0.001);
    }

    public function test_all_metals_adds_the_values_of_every_metal(): void
    {
        $all = $this->summary(null);
        $gold = $this->summary(Metal::GOLD);
        $silver = $this->summary($this->silver);

        $this->assertCount(4, $all['rows']);
        foreach (['qty', 'value'] as $metric) {
            $this->assertEqualsWithDelta(
                $gold['totals']['all']['closing'][$metric] + $silver['totals']['all']['closing'][$metric],
                $all['totals']['all']['closing'][$metric],
                0.001,
            );
        }
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_page_has_a_tab_per_metal_and_all_metals_has_no_grams(): void
    {
        $all = $this->get('/stockledger?period=all')
            ->assertOk()
            ->assertSee('All metals')
            ->assertSee('metal=metal-'.$this->silver, false);
        $table = $this->reportTable($all->getContent());
        $this->assertStringContainsString($this->code['gold'], $table);
        $this->assertStringContainsString($this->code['silver'], $table);
        $this->assertStringNotContainsString('P.Wt', $table);
        $this->assertStringNotContainsString('G.Wt', $table);
        $this->assertStringNotContainsString('P.Wt', $this->totalsTable($all->getContent()));

        $silver = $this->get('/stockledger?period=all&metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Stock Ledger — SLM Silver');
        $table = $this->reportTable($silver->getContent());
        $this->assertStringContainsString($this->code['silver'], $table);
        $this->assertStringNotContainsString($this->code['gold'], $table);
        $this->assertStringContainsString('P.Wt', $table);
        $this->assertStringContainsString(number_format(24 + 11 * 3.5, (int) cfg('amount_accuracy')), $table);
        // the line opens its detail on the same tab
        $this->assertStringContainsString('metal=metal-'.$this->silver, $table);

        $gold = $this->get('/stockledger?period=all&metal=gold')->assertOk()->assertSee('Stock Ledger — Gold');
        $table = $this->reportTable($gold->getContent());
        $this->assertStringContainsString($this->code['gold'], $table);
        $this->assertStringNotContainsString($this->code['silver'], $table);
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_page_has_a_tab_per_metal_and_all_metals_has_no_grams(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $all = Livewire::actingAs($this->admin)
            ->test(StockLedger::class, ['filters' => ['period' => 'all']])
            ->assertSee('All metals')
            ->assertSee($this->code['gold'])
            ->assertSee($this->code['silver'])
            ->assertSee('metal=metal-'.$this->silver, false)
            ->assertDontSee('P.Wt')
            ->assertDontSee('G.Wt');
        $this->assertFalse($all->instance()->showGrams());
        $this->assertSame('Stock Ledger', $all->instance()->getTitle());

        $silver = Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(StockLedger::class, ['filters' => ['period' => 'all']])
            ->assertSee('Stock Ledger — SLM Silver')
            ->assertSee($this->code['silver'])
            ->assertDontSee($this->code['gold'])
            ->assertSee('P.Wt');

        $page = $silver->instance();
        $this->assertSame(['b:'.$this->code['silver'], 'i:'.$this->item['silverLoose']], array_column($page->report()['rows'], 'key'));
        $this->assertEqualsWithDelta(24 + 38.5 + 350, $page->report()['totals']['all']['closing']['value'], 0.001);
        // Print and the lines' details stay on the open tab; the export file is named after it
        $this->assertStringContainsString('metal=metal-'.$this->silver, $page->printUrl());
        $this->assertStringContainsString('metal=metal-'.$this->silver, $page->rowUrl($page->report()['rows'][0]));
        $this->assertSame('Stock Ledger — SLM Silver', $page->getTitle());
    }

    // ------------------------------------------------------------------ helpers

    /** The report's own table (id="table") of the Classic page, without the layout's modals. */
    private function reportTable(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }

    /** The Totals table of the Classic page. */
    private function totalsTable(string $html): string
    {
        $start = strpos($html, 'sl-totals');
        $this->assertNotFalse($start, 'the totals table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
