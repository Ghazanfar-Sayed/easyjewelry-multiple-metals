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
 * shows the currency balance and one gram column per metal ("Gold Balance (g)", "PBT Silver Balance (g)"),
 * each with its own overall total (no TOTAL row per party type) and never one figure adding the metals; a metal tab that metal's grams
 * (PartyBalanceService::metalBalances()); a branch trading one metal no tab bar and the lumped figure as before.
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

        // All metals: money + a gram figure per metal, never the lumped one; a party with grams but no
        // money is still no zero party
        $gold = 'metal_'.Metal::GOLD;
        $silver = 'metal_'.$this->silver;
        $all = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'all', true));
        $mixed = $row($all, 'PBT Mixed Party');
        $this->assertArrayNotHasKey('metal', $mixed);
        $this->assertStringStartsWith($this->w(-30).' ', $mixed[$gold]);
        $this->assertStringStartsWith($this->w(-70).' ', $mixed[$silver]);
        $this->assertArrayHasKey('currency', $mixed);
        $silverOnly = $row($all, 'PBT Silver Only');
        $this->assertStringStartsWith($this->w(0).' ', $silverOnly[$gold]);
        $this->assertStringStartsWith($this->w(9).' ', $silverOnly[$silver]);
        // no TOTAL row per party type: the one overall total ends the list, each metal on its own
        // (−30 g gold, −61 g silver) and the money (500)
        $totals = fn (array $rows) => array_values(array_filter($rows, fn (array $r) => ! isset($r['_id'])));
        $this->assertCount(1, $totals($all), 'one total row');
        $total = collect($all)->last();
        $this->assertSame('GRAND TOTAL', strip_tags((string) $total['name']));
        $this->assertSame('', $total['type']);
        $this->assertArrayNotHasKey('metal', $total);
        $this->assertStringStartsWith($this->w(-30).' ', strip_tags($total[$gold]));
        $this->assertStringStartsWith($this->w(-61).' ', strip_tags($total[$silver]));
        $this->assertStringStartsWith(number_format(500, (int) cfg('amount_accuracy')).' ', strip_tags($total['currency']));
        $this->assertStringNotContainsString($this->w(-91), implode(' ', array_map(fn (array $r) => implode(' ', $r), $all)), 'no mixed gram total');

        // Silver: that metal's grams, the opening-only party is listed
        $silver = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'metal-'.$this->silver, true));
        $this->assertStringStartsWith($this->w(-70).' ', $row($silver, 'PBT Mixed Party')['metal']);
        $this->assertStringStartsWith($this->w(9).' ', $row($silver, 'PBT Silver Only')['metal']);
        $this->assertStringContainsString($this->w(-61).' ', collect($silver)->last()['metal']);
        $this->assertCount(1, $totals($silver), 'one total row');
        $this->assertSame('GRAND TOTAL', strip_tags((string) collect($silver)->last()['name']));

        // Gold: the gold part only; the silver-only party is zero and hidden
        $gold = PartyBalances::rows(null, false, MetalTabs::make($this->branch, 'gold', true));
        $this->assertStringStartsWith($this->w(-30).' ', $row($gold, 'PBT Mixed Party')['metal']);
        $this->assertNull($row($gold, 'PBT Silver Only'));
        $this->assertCount(1, $totals($gold), 'one total row');
        $this->assertStringStartsWith($this->w(-30).' ', strip_tags(collect($gold)->last()['metal']));

        // no tab bar: one total row too
        $this->assertCount(1, $totals(PartyBalances::rows(null, false)), 'one total row');

        // no tabs (the AI tool, a one-metal branch): the lumped figure as before
        $this->assertStringStartsWith($this->w(-100).' ', $row(PartyBalances::rows(null, false), 'PBT Mixed Party')['metal']);
    }

    public function test_the_classic_page_has_a_tab_per_metal(): void
    {
        $all = $this->get('/partybalances')->assertOk()->assertSee('metal-tabs', false)->assertSee('metal=metal-'.$this->silver, false);
        $table = $this->reportTable($all->getContent());
        $this->assertStringContainsString('PBT Mixed Party', $table);
        // All metals: the currency balance and a gram column per metal, never the lumped Metal Balance
        $this->assertMatchesRegularExpression('~<th>Type</th>\s*<th>Name</th>\s*<th>Gold Balance \(g\)</th>\s*<th>PBT Silver Balance \(g\)</th>\s*<th>Currency Balance</th>~', $table);
        $this->assertStringNotContainsString('Metal Balance', $table);
        $this->assertStringContainsString($this->w(-30).' <b>g</b>', $table);
        $this->assertStringContainsString($this->w(-70).' <b>g</b>', $table);
        $this->assertStringContainsString($this->w(9).' <b>g</b>', $table);
        // the per-metal totals (tfoot), no mixed total and no lumped figure
        $this->assertMatchesRegularExpression('~<tfoot>.*'.preg_quote($this->w(-30), '~').' <b>g</b>.*'.preg_quote($this->w(-61), '~').' <b>g</b>.*</tfoot>~s', $all->getContent());
        $this->assertStringNotContainsString($this->w(-91).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-100).' <b>g</b>', $table);
        $this->assertStringContainsString('PBT Silver Only', $table);
        // no TOTAL row per party type: only the labelled overall total of the <tfoot> (which Export / Print carry)
        $this->assertStringNotContainsString('<b>TOTAL</b>', $table);
        $this->assertSame(1, substr_count($table, 'TOTAL'));
        $this->assertMatchesRegularExpression('~<tfoot>\s*<tr>\s*<th></th>\s*<th>GRAND TOTAL</th>\s*<th>'.preg_quote($this->w(-30), '~').' <b>g</b></th>\s*<th>'.preg_quote($this->w(-61), '~').' <b>g</b></th>\s*<th>'.preg_quote(number_format(500, (int) cfg('amount_accuracy')), '~').' <b>~', $table);
        $this->assertStringContainsString('footer : true', $all->getContent());
        // Export: every column but the actions (Type, Name, Gold, Silver, Currency, Last change)
        $this->assertStringContainsString('var columns = [0,1,2,3,4,5];', $all->getContent());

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
        $this->assertStringNotContainsString('Balance (g)', $gold);
        $this->assertSame(1, substr_count($gold, 'TOTAL'));
        $this->assertMatchesRegularExpression('~<th>GRAND TOTAL</th>\s*<th>'.preg_quote($this->w(-30), '~').' <b>g</b></th>~', $gold);
    }

    public function test_the_filament_page_has_a_tab_per_metal(): void
    {
        Livewire::test(PartyBalances::class)
            ->assertSee('PBT Mixed Party')
            ->assertDontSee('Metal Balance')
            ->assertSeeInOrder(['Gold Balance (g)', 'PBT Silver Balance (g)', 'Currency Balance'])
            ->assertSee($this->w(-30).' <b>g</b>', false)
            ->assertSee($this->w(-70).' <b>g</b>', false)
            ->assertSee($this->w(-61).' <b>g</b>', false)
            ->assertDontSee($this->w(-91).' <b>g</b>', false)
            ->assertSee('PBT Silver Only')
            ->assertSee('metal=metal-'.$this->silver, false);

        // the export holds the same columns
        $csv = $this->download(Livewire::test(PartyBalances::class)->callAction('exportCsv'));
        $this->assertStringContainsString('Type,Name,"Gold Balance (g)","PBT Silver Balance (g)","Currency Balance"', $csv);
        $this->assertMatchesRegularExpression('~PBT Mixed Party[^\n]*,'.preg_quote($this->w(-30), '~').' g,'.preg_quote($this->w(-70), '~').' g,~', str_replace('"', '', $csv));
        // no TOTAL line per party type: the export ends with the one overall total
        $lines = array_values(array_filter(explode("\n", str_replace('"', '', $csv)), fn (string $l) => trim($l) !== ''));
        $this->assertCount(1, array_filter($lines, fn (string $l) => str_contains($l, 'TOTAL')));
        $this->assertMatchesRegularExpression('~^,GRAND TOTAL,'.preg_quote($this->w(-30), '~').' g,'.preg_quote($this->w(-61), '~').' g,~', end($lines));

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
            ->assertDontSee('Balance (g)')
            ->assertSee('PBT Gold Party')
            ->assertDontSee('metal=gold', false);

        // by Salesman: one Metal Balance column, as before
        $table = $this->reportTable($this->get('/partybalancesbysalesman?branch='.$this->goldBranch)->assertOk()->assertDontSee('metal-tabs', false)->getContent());
        $this->assertStringContainsString('<th>Metal Balance</th>', $table);
        $this->assertStringNotContainsString('Balance (g)', $table);
    }

    // ------------------------------------------------------------------ Party Balances by Salesman

    public function test_by_salesman_splits_each_tab(): void
    {
        $build = fn (string $tab) => PartyBalancesBySalesman::build(null, $this->branch, null, true, MetalTabs::make($this->branch, $tab, true));
        $creator = fn (array $report) => collect($report['groups'])->firstWhere('user', 900001);

        $all = $build('all');
        $this->assertFalse($all['show_metal']);
        $this->assertSame(0.0, $creator($all)['metal']);
        // All metals: each metal on its own, per row, user, grand total and party total
        $this->assertSame([Metal::GOLD => 'Gold', $this->silver => 'PBT Silver'], $all['metal_columns']);
        $this->assertEqualsWithDelta(-30, $creator($all)['metals'][Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(-70, $creator($all)['metals'][$this->silver], 1e-9);
        $mixed = collect($creator($all)['rows'])->firstWhere('partyname', 'PBT Mixed Party PBT-1');
        $this->assertEqualsWithDelta(-30, $mixed['metals'][Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(-70, $mixed['party_metals'][$this->silver], 1e-9);
        $this->assertEqualsWithDelta(-30, $all['metals'][Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(-61, $all['metals'][$this->silver], 1e-9);
        $this->assertEqualsWithDelta(-30, $all['party_metals'][Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(-61, $all['party_metals'][$this->silver], 1e-9);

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
        $this->assertMatchesRegularExpression('~<th>Party</th>\s*<th>Gold Balance \(g\)</th>\s*<th>PBT Silver Balance \(g\)</th>\s*<th>Currency Balance</th>\s*<th>Party total</th>~', $table);
        $this->assertStringNotContainsString('Metal Balance', $table);
        $this->assertStringContainsString($this->w(-70).' <b>g</b>', $table);
        // Party total names each metal, never one gram figure of both
        $this->assertStringContainsString('Gold '.$this->w(-30).' <b>g</b> / PBT Silver '.$this->w(-70).' <b>g</b> / ', $table);
        $this->assertStringNotContainsString($this->w(-100).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-91).' <b>g</b>', $table);
        $this->assertStringContainsString('var columns = [0,1,2,3,4,5,6];', $all->getContent());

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
            ->assertSeeInOrder(['Gold Balance (g)', 'PBT Silver Balance (g)', 'Currency Balance', 'Party total'])
            ->assertSee('Gold '.$this->w(-30).' <b>g</b> / PBT Silver '.$this->w(-70).' <b>g</b> / ', false)
            ->assertSee($this->w(-61).' <b>g</b>', false)
            ->assertDontSee($this->w(-100).' <b>g</b>', false)
            ->assertSee('metal=metal-'.$this->silver, false);

        $csv = $this->download(Livewire::test(PartyBalancesBySalesmanPage::class)->callAction('exportCsv'));
        $this->assertStringContainsString('Salesman,Type,Party,"Gold Balance (g)","PBT Silver Balance (g)","Currency Balance","Party total"', $csv);

        Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(PartyBalancesBySalesmanPage::class)
            ->assertSee('PBT Silver Balance')
            ->assertSee($this->w(-70).' <b>g</b>', false)
            ->assertDontSee($this->w(-30).' <b>g</b>', false);
    }

    /** The file a Filament Export action handed out. */
    private function download($component): string
    {
        $download = $component->effects['download'] ?? null;
        $this->assertNotNull($download, 'a file is handed out');

        return base64_decode($download['content']);
    }

    /** The report's own table (id="table") of a Classic page, without the layout's modals. */
    private function reportTable(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
