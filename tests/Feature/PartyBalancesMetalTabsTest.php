<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\PartyBalancesBySalesman as PartyBalancesBySalesmanPage;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\PartyBalancesBySalesman;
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
 * The metal tabs of Party Balances and Party Balances by Salesman, both UIs: "All metals" (the default)
 * shows the currency balances only, a metal tab that metal's grams (PartyBalanceService::metalBalances()),
 * a branch trading one metal no tab bar and the lumped figure as before.
 *
 * A branch trading Gold and "PBT Silver"; its party bought, Unfix, 30 g of gold and 70 g of silver
 * (the party is owed 100 g, −30 / −70 per metal) and owes 500 in money; a second party of the branch has
 * a silver debit opening of 9 g and no money. The admin acts with that branch as his own.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyBalancesMetalTabsTest.php
 */
class PartyBalancesMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $goldBranch;

    private int $silver;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'PBT Mixed Branch']);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'PBT Gold Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PBT Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);
        Metal::flush();

        $gold = $this->row('tbl_item', ['item_code' => 'PBT-GOLD', 'description' => 'PBT gold', 'karat' => '22', 'metal_type_id' => Metal::GOLD]);
        $silver = $this->row('tbl_item', ['item_code' => 'PBT-SILVER', 'description' => 'PBT silver', 'karat' => '925', 'metal_type_id' => $this->silver]);

        $party = $this->row('tbl_party', ['party_name' => 'PBT Mixed Party', 'contact_number' => 'PBT-1', 'type' => 2, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 500, 'currency_opening_creditdebit' => 1]);
        $this->row('tbl_party', ['party_name' => 'PBT Silver Only', 'contact_number' => 'PBT-2', 'type' => 2, 'currency' => 1, 'branch' => $this->branch,
            'metal_opening_balance' => 9, 'metal_opening_creditdebit' => 1, 'metal_opening_metal_type_id' => $this->silver]);
        // a party of the gold branch, whose report has no tab bar
        $this->row('tbl_party', ['party_name' => 'PBT Gold Party', 'contact_number' => 'PBT-3', 'type' => 2, 'currency' => 1, 'branch' => $this->goldBranch,
            'metal_opening_balance' => 4, 'metal_opening_creditdebit' => 1]);

        $bill = $this->row('tbl_bill', ['billtype' => 1, 'date' => '2026-03-01', 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 100, 'totalgweight' => 100, 'branch' => $this->branch, 'creator' => 900001]);
        foreach ([$gold => 30, $silver => 70] as $item => $pweight) {
            $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $item, 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->branch]);
        }

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    private function w(float $v): string
    {
        return number_format($v, (int) cfg('weight_accuracy'));
    }

    // ------------------------------------------------------------------ Party Balances

    public function test_the_rows_of_each_tab(): void
    {
        $row = fn (array $rows, string $name) => collect($rows)->first(fn (array $r) => str_contains((string) ($r['name'] ?? ''), $name));

        // All metals: money only; a party with grams but no money is still no zero party
        $all = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'all', true));
        $this->assertArrayNotHasKey('metal', $row($all, 'PBT Mixed Party'));
        $this->assertArrayNotHasKey('metal', $row($all, 'PBT Silver Only'));
        $this->assertArrayNotHasKey('metal', collect($all)->last());

        // Silver: that metal's grams, the opening-only party is listed
        $silver = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'metal-'.$this->silver, true));
        $this->assertStringStartsWith($this->w(-70).' ', $row($silver, 'PBT Mixed Party')['metal']);
        $this->assertStringStartsWith($this->w(9).' ', $row($silver, 'PBT Silver Only')['metal']);
        $this->assertStringContainsString($this->w(-61).' ', collect($silver)->last()['metal']);

        // Gold: the gold part only; the silver-only party is zero and hidden
        $gold = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'gold', true));
        $this->assertStringStartsWith($this->w(-30).' ', $row($gold, 'PBT Mixed Party')['metal']);
        $this->assertNull($row($gold, 'PBT Silver Only'));

        // no tabs (the AI tool, a one-metal branch): the lumped figure as before
        $this->assertStringStartsWith($this->w(-100).' ', $row(PartyBalances::rows(null, false), 'PBT Mixed Party')['metal']);
    }

    public function test_the_classic_page_has_a_tab_per_metal(): void
    {
        $all = $this->get('/partybalances')->assertOk()->assertSee('metal-tabs', false)->assertSee('metal=metal-'.$this->silver, false);
        $table = $this->reportTable($all->getContent());
        $this->assertStringContainsString('PBT Mixed Party', $table);
        $this->assertStringNotContainsString('Metal Balance', $table);
        $this->assertStringNotContainsString('<b>g</b>', $table);
        $this->assertStringContainsString('PBT Silver Only', $table);

        $silver = $this->get('/partybalances?metal=metal-'.$this->silver)->assertOk()->assertSee('Party Balances — PBT Silver');
        $table = $this->reportTable($silver->getContent());
        $this->assertStringContainsString('PBT Silver Balance', $table);
        $this->assertStringContainsString($this->w(-70).' <b>g</b>', $table);
        $this->assertStringContainsString('PBT Silver Only', $table);
        // never the gold grams, nor the lumped figure
        $this->assertStringNotContainsString($this->w(-30).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-100).' <b>g</b>', $table);
        // the date filter and Show Zero keep the tab
        // (@json escapes the &)
        $this->assertMatchesRegularExpression('~var metal = "[^"]*metal=metal-'.$this->silver.'"~', $silver->getContent());

        $gold = $this->reportTable($this->get('/partybalances?metal=gold')->assertOk()->getContent());
        $this->assertStringContainsString($this->w(-30).' <b>g</b>', $gold);
        $this->assertStringNotContainsString($this->w(-70).' <b>g</b>', $gold);
    }

    public function test_the_filament_page_has_a_tab_per_metal(): void
    {
        Livewire::test(PartyBalances::class)
            ->assertSee('PBT Mixed Party')
            ->assertDontSee('Metal Balance')
            ->assertSee('PBT Silver Only')
            ->assertSee('metal=metal-'.$this->silver, false);

        Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(PartyBalances::class)
            ->assertSee('Party Balances — PBT Silver')
            ->assertSee('PBT Silver Balance')
            ->assertSee($this->w(-70).' <b>g</b>', false)
            ->assertDontSee($this->w(-30).' <b>g</b>', false)
            ->assertSee('PBT Silver Only');
    }

    public function test_a_one_metal_branch_has_no_tabs(): void
    {
        $this->admin->branch = $this->goldBranch;

        $table = $this->reportTable($this->get('/partybalances')->assertOk()->assertDontSee('metal-tabs', false)->getContent());
        $this->assertStringContainsString('Metal Balance', $table);
        $this->assertStringContainsString($this->w(4).' <b>g</b>', $table);

        Livewire::test(PartyBalances::class)
            ->assertSee('Metal Balance')
            ->assertSee('PBT Gold Party')
            ->assertDontSee('metal=gold', false);
    }

    // ------------------------------------------------------------------ Party Balances by Salesman

    public function test_by_salesman_splits_each_tab(): void
    {
        $build = fn (string $tab) => PartyBalancesBySalesman::build(null, $this->branch, null, true, MetalTabs::make($this->branch, $tab, true));
        $creator = fn (array $report) => collect($report['groups'])->firstWhere('user', 900001);

        $all = $build('all');
        $this->assertFalse($all['show_metal']);
        $this->assertSame(0.0, $creator($all)['metal']);

        $silver = $build('metal-'.$this->silver);
        $this->assertTrue($silver['show_metal']);
        $this->assertEqualsWithDelta(-70, $creator($silver)['metal'], 1e-9);
        $this->assertEqualsWithDelta(-70 + 9, $silver['party_metal'], 1e-9);

        $gold = $build('gold');
        $this->assertEqualsWithDelta(-30, $creator($gold)['metal'], 1e-9);
        $this->assertEqualsWithDelta(-30, $gold['party_metal'], 1e-9);
        // the gold and the silver tab add up to the lumped figure
        $this->assertEqualsWithDelta(PartyBalancesBySalesman::build(null, $this->branch, null, true)['party_metal'], $gold['party_metal'] + $silver['party_metal'], 1e-9);
    }

    public function test_by_salesman_pages_have_a_tab_per_metal(): void
    {
        $all = $this->get('/partybalancesbysalesman')->assertOk()->assertSee('metal-tabs', false);
        $table = $this->reportTable($all->getContent());
        $this->assertStringContainsString('PBT Mixed Party', $table);
        $this->assertStringNotContainsString('Metal Balance', $table);
        $this->assertStringNotContainsString('<b>g</b>', $table);

        $silver = $this->get('/partybalancesbysalesman?metal=metal-'.$this->silver)->assertOk()
            ->assertSee('Party Balances by Salesman — PBT Silver')
            // the filter form keeps the tab
            ->assertSee('name="metal" value="metal-'.$this->silver.'"', false);
        $table = $this->reportTable($silver->getContent());
        $this->assertStringContainsString('PBT Silver Balance', $table);
        $this->assertStringContainsString($this->w(-70).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-30).' <b>g</b>', $table);

        Livewire::test(PartyBalancesBySalesmanPage::class)
            ->assertSee('PBT Mixed Party')
            ->assertDontSee('Metal Balance')
            ->assertSee('metal=metal-'.$this->silver, false);

        Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(PartyBalancesBySalesmanPage::class)
            ->assertSee('PBT Silver Balance')
            ->assertSee($this->w(-70).' <b>g</b>', false)
            ->assertDontSee($this->w(-30).' <b>g</b>', false);
    }

    /** The report's own table (id="table") of a Classic page, without the layout's modals. */
    private function reportTable(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
