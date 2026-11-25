<?php

namespace Tests\Feature;

use App\Filament\Pages\BranchStock;
use App\Filament\Resources\Barcodes\Pages\ListBarcodes;
use App\Filament\Widgets\Home\GoldStock;
use App\Http\Controllers\Pages\BranchController;
use App\Models\ItemBarcode;
use App\Models\User;
use App\Services\HomeDashboard;
use App\Services\MetalRates;
use App\Support\BalanceCache;
use App\Support\Metal;
use App\Support\QuickActions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The stock pages with the metal types, on both UIs: Branch Stock (a tab per metal, a purity check per
 * metal), the home "Gold rate & stock" card (a row per metal, each valued at its own rate), the items
 * list (a Metal filter, footer totals per metal) and the barcode search (a Metal column and filter).
 *
 * Two branches of their own: one trading Gold only, one trading Gold and "MST Silver" (rate 3.5 per
 * pure gram). On the mixed branch one available barcode of each metal (12 g gross; gold 11 g pure,
 * silver 11.1 g pure = its standard purity 0.925). The admin acts with the mixed branch as his own.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalStockPagesTest.php
 */
class MetalStockPagesTest extends TestCase
{
    use InsertsLegacyRows;

    private int $goldBranch;

    private int $mixedBranch;

    private int $silver;

    /** @var array<string, int> item ids: gold, silver */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MST Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'MST Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MST Silver', 'rate' => 3.5]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'MST-GOLD', 'description' => 'MST gold ring', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'MST-SILVER', 'description' => 'MST silver ring', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 1, 'metal_type_id' => $this->silver]),
        ];

        foreach (['gold' => ['MST-BC-G', 11], 'silver' => ['MST-BC-S', 11.1]] as $item => [$barcode, $pweight]) {
            $this->row('tbl_item_barcode', ['barcode' => $barcode, 'item_id' => $this->item[$item], 'gweight' => 12, 'pweight' => $pweight, 'available' => 0, 'layaway' => 0, 'in_type' => 4, 'in_ref_id' => 0, 'branch' => $this->mixedBranch]);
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
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Branch Stock

    public function test_branch_stock_rows_and_purity_are_per_metal(): void
    {
        $gold = BranchStock::build($this->mixedBranch, false, Metal::GOLD);
        $silver = BranchStock::build($this->mixedBranch, false, $this->silver);

        $this->assertContains('MST-GOLD', $this->codes($gold));
        $this->assertNotContains('MST-SILVER', $this->codes($gold));
        $this->assertSame(['MST-SILVER'], $this->codes($silver));
        $this->assertEqualsWithDelta(12, $silver['totals']['gweight'], 0.0001);
        $this->assertEqualsWithDelta(11.1, $silver['totals']['pweight'], 0.0001);

        // silver: checked against its items' standard purity (0.925 = 11.1 / 12)
        $this->assertSame('Fineness 925', $silver['groups']['925']['label']);
        $this->assertTrue($silver['groups']['925']['purity_ok']);
        $this->assertSame('Karat 22', $gold['groups']['22']['label']);

        // without a standard purity there is no check; Gold keeps the karat map
        $this->assertNull(BranchController::purityStatus($this->silver, '925', 0.9, null));
        $this->assertFalse(BranchController::purityStatus($this->silver, '925', 0.9, 0.925));
        $this->assertTrue(BranchController::purityStatus(Metal::GOLD, '22', 0.92));
        $this->assertFalse(BranchController::purityStatus(Metal::GOLD, '22', 0.925, 0.925));

        // every metal (the home card): rows carry their metal
        $all = BranchStock::build($this->mixedBranch, false);
        $metals = [];
        foreach ($all['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $metals[$row['item_code']] = $row['metal'];
            }
        }
        $this->assertSame($this->silver, $metals['MST-SILVER']);
        $this->assertSame(Metal::GOLD, $metals['MST-GOLD']);
    }

    public function test_the_classic_branch_stock_has_a_tab_per_metal(): void
    {
        $gold = $this->actingAs($this->admin)->get('/branch?branch='.$this->mixedBranch)->assertOk()
            ->assertSee('MST Mixed Branch — Gold')
            ->assertSee('metal-tabs', false)
            ->assertSee('metal=metal-'.$this->silver, false);
        $table = $this->table($gold->getContent());
        $this->assertStringContainsString('MST-GOLD', $table);
        $this->assertStringNotContainsString('MST-SILVER', $table);

        $silver = $this->actingAs($this->admin)->get('/branch?branch='.$this->mixedBranch.'&metal=metal-'.$this->silver)->assertOk()
            ->assertSee('MST Mixed Branch — MST Silver')
            // the zero switch stays on the tab
            ->assertSee('show_zero=1&amp;metal=metal-'.$this->silver, false);
        $table = $this->table($silver->getContent());
        $this->assertStringContainsString('MST-SILVER', $table);
        $this->assertStringContainsString('Fineness 925', $table);
        $this->assertStringNotContainsString('MST-GOLD', $table);
        $this->assertStringContainsString(number_format(12, (int) cfg('weight_accuracy')).' g', $table);

        // a branch trading Gold only: no tab bar
        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin)->get('/branch?branch='.$this->goldBranch)->assertOk()
            ->assertDontSee('metal-tabs', false)
            ->assertDontSee('MST Gold Branch — Gold');
    }

    public function test_the_filament_branch_stock_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['branch' => $this->mixedBranch])
            ->actingAs($this->admin)
            ->test(BranchStock::class)
            ->assertSee('Branches — Gold')
            ->assertSee('MST-GOLD')
            ->assertDontSee('MST-SILVER')
            // the tab links keep the branch
            ->assertSee('branch='.$this->mixedBranch.'&amp;metal=metal-'.$this->silver, false);

        $silver = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(BranchStock::class)
            ->assertSee('Branches — MST Silver')
            ->assertSee('MST-SILVER')
            ->assertSee('Fineness 925')
            ->assertDontSee('MST-GOLD');

        $this->assertSame(['MST-SILVER'], $this->codes($silver->instance()->report()));
        $this->assertStringContainsString('metal=metal-'.$this->silver, $silver->instance()->printUrl());

        $this->admin->branch = $this->goldBranch;
        Livewire::withQueryParams(['branch' => $this->goldBranch])
            ->actingAs($this->admin)
            ->test(BranchStock::class)
            ->assertDontSee('Branches — Gold');
    }

    // ------------------------------------------------------------------ home stock card

    public function test_the_home_card_values_each_metal_at_its_own_rate(): void
    {
        $this->actingAs($this->admin);

        $d = (new HomeDashboard)->goldAndStock($this->mixedBranch);
        $this->assertFalse($d['goldOnly']);
        $this->assertSame([Metal::GOLD, $this->silver], array_column($d['metals'], 'id'));

        [$gold, $silver] = $d['metals'];
        $this->assertEqualsWithDelta(12 * MetalRates::for('22'), $gold['total']['value'], 0.001);
        $this->assertEqualsWithDelta(11.1 * 3.5, $silver['total']['value'], 0.001);
        $this->assertEqualsWithDelta(11.1, $silver['total']['pweight'], 0.0001);
        $this->assertEqualsWithDelta($gold['total']['value'] + $silver['total']['value'], $d['value'], 0.001);
        // the Gold figures stay Gold only (silver is never unpriced gold)
        $this->assertEqualsWithDelta(12, $d['total']['gweight'], 0.0001);
        $this->assertSame($gold['total'], $d['total']);
        $this->assertSame(MetalRates::for('22') > 0 ? 0.0 : 12.0, $d['unpriced']);

        $this->assertSame('Metal rates & stock', HomeDashboard::title('stock', $this->mixedBranch));
        $this->assertSame('Gold rate & stock', HomeDashboard::title('stock', $this->goldBranch));

        $html = view('home.widgets.stock', ['d' => $d, 'ui' => QuickActions::CLASSIC])->render();
        $this->assertStringContainsString('MST Silver', $html);
        $this->assertStringContainsString(HomeDashboard::rate(3.5).' '.$d['base'].' / g pure', $html);
        $this->assertStringContainsString(HomeDashboard::amount(11.1 * 3.5), $html);

        // no rate set: said so, not valued
        DB::table('tbl_metal_type')->where('id', $this->silver)->update(['rate' => 0]);
        Metal::flush();
        $d = (new HomeDashboard)->goldAndStock($this->mixedBranch);
        $this->assertSame(0.0, $d['metals'][1]['total']['value']);
        $html = view('home.widgets.stock', ['d' => $d, 'ui' => QuickActions::CLASSIC])->render();
        $this->assertStringContainsString('no rate set', $html);
        $this->assertStringContainsString('MST Silver has no rate set', $html);
    }

    public function test_the_home_card_of_a_gold_only_branch_is_unchanged(): void
    {
        $this->row('tbl_item_barcode', ['barcode' => 'MST-BC-G2', 'item_id' => $this->item['gold'], 'gweight' => 5, 'pweight' => 4.58, 'available' => 0, 'layaway' => 0, 'in_type' => 4, 'in_ref_id' => 0, 'branch' => $this->goldBranch]);
        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin);

        $d = (new HomeDashboard)->goldAndStock($this->goldBranch);
        $this->assertTrue($d['goldOnly']);
        $this->assertEqualsWithDelta(5, $d['total']['gweight'], 0.0001);
        $this->assertEqualsWithDelta(5 * MetalRates::for('22'), $d['value'], 0.001);

        $html = view('home.widgets.stock', ['d' => $d, 'ui' => QuickActions::CLASSIC])->render();
        $this->assertStringContainsString('Gold '.MetalRates::PRIMARY_KARAT.'K today', $html);
        $this->assertStringContainsString("Value = gross weight × today's rate of its karat.", $html);
        $this->assertStringNotContainsString('/ g pure', $html);
    }

    public function test_both_uis_title_the_card_by_the_metals(): void
    {
        $this->actingAs($this->admin);

        $this->get('/insights')->assertOk()->assertSee('Metal rates &amp; stock', false);
        $this->get('/insights/widget/stock')->assertOk()->assertSee('MST Silver')->assertSee('/ g pure');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(GoldStock::class, ['pageFilters' => ['branch' => 0]])
            ->assertOk()
            ->assertSee('Metal rates &amp; stock', false)
            ->assertSee('MST Silver');

        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin);
        $this->get('/insights')->assertOk()->assertSee('Gold rate &amp; stock', false)->assertDontSee('Metal rates &amp; stock', false);
        Livewire::test(GoldStock::class, ['pageFilters' => ['branch' => 0]])
            ->assertOk()
            ->assertSee('Gold rate &amp; stock', false);
    }

    // ------------------------------------------------------------------ items list

    public function test_the_classic_items_list_totals_each_metal_and_filters(): void
    {
        $w = fn (float $v) => number_format($v, (int) cfg('weight_accuracy'));

        $html = (string) $this->actingAs($this->admin)->get('/viewitems')->assertOk()
            ->assertSee('id="itemmetal"', false)
            ->getContent();
        $footer = $this->footer($html);
        $this->assertStringContainsString('data-metal="'.Metal::GOLD.'"', $footer);
        $this->assertStringContainsString('data-metal="'.$this->silver.'"', $footer);

        $html = (string) $this->actingAs($this->admin)->get('/viewitems?metal='.$this->silver)->assertOk()->getContent();
        $table = $this->table($html);
        $this->assertStringContainsString('MST-SILVER', $table);
        $this->assertStringNotContainsString('MST-GOLD', $table);
        $footer = $this->footer($html);
        $this->assertSame(1, substr_count($footer, 'ej-metal-total'));
        $this->assertStringContainsString('MST Silver', $footer);
        $this->assertStringContainsString($w(12).'  <b>g</b>', $footer);
        $this->assertStringContainsString($w(11.1).'  <b>g</b>', $footer);
    }

    // ------------------------------------------------------------------ barcode search

    public function test_the_classic_barcode_search_has_a_metal_column_and_filter(): void
    {
        $html = (string) $this->actingAs($this->admin)->get('/viewbarcodes')->assertOk()
            ->assertSee('id="barcodemetal"', false)
            ->getContent();
        $table = $this->table($html);
        $this->assertStringContainsString('<th>Metal</th>', $table);
        $this->assertStringContainsString('MST-BC-G', $table);
        $this->assertStringContainsString('MST-BC-S', $table);
        $this->assertStringContainsString('<td>MST Silver</td>', $table);

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewbarcodes?metal='.$this->silver)->assertOk()->getContent());
        $this->assertStringContainsString('MST-BC-S', $table);
        $this->assertStringNotContainsString('MST-BC-G', $table);

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewbarcodes?metal='.Metal::GOLD)->assertOk()->getContent());
        $this->assertStringContainsString('MST-BC-G', $table);
        $this->assertStringNotContainsString('MST-BC-S', $table);
    }

    public function test_the_filament_barcode_search_has_a_metal_column_and_filter(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $gold = ItemBarcode::where('barcode', 'MST-BC-G')->firstOrFail();
        $silver = ItemBarcode::where('barcode', 'MST-BC-S')->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(ListBarcodes::class)
            ->assertTableColumnExists('metal')
            ->assertTableColumnStateSet('metal', 'MST Silver', $silver)
            ->assertTableColumnStateSet('metal', 'Gold', $gold)
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$silver])
            ->assertCanNotSeeTableRecords([$gold])
            ->filterTable('metal', Metal::GOLD)
            ->assertCanSeeTableRecords([$gold])
            ->assertCanNotSeeTableRecords([$silver]);
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<string> the item codes of a BranchStock::build() report */
    private function codes(array $report): array
    {
        $codes = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $codes[] = $row['item_code'];
            }
        }

        return $codes;
    }

    /** The page's own table (id="table") of a Classic page, without the layout's modals. */
    private function table(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the page table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }

    private function footer(string $html): string
    {
        $table = $this->table($html);

        return substr($table, (int) strpos($table, '<tfoot>'));
    }
}
