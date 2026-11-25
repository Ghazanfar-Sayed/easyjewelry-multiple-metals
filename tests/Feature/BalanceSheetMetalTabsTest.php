<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\CompanyBalanceSheet;
use App\Filament\Pages\Reports\ProfitAndLossSheet;
use App\Models\User;
use App\Services\MetalPosition;
use App\Services\MetalRates;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the three balance sheets — Balance Sheet (balancesheet1), Company Balance Sheet
 * (companybalancesheet) and Metal & Currency Position (profitandlosssheet) — on both UIs, and the per
 * metal figures behind them (App\Services\MetalPosition).
 *
 * A branch of its own trading Gold and "BSM Silver" (rate 3.5 per pure gram), and one trading Gold only.
 * On the mixed branch: an available gold barcode (11 g pure) and silver barcode (20 g), 5 g of
 * non-barcoded silver left, a party owed 30 g of gold and 70 g of silver (an Unfix purchase), a party
 * with a 4 g silver debit opening, and a Metal Opening of 3 g gold + 6 g silver (gross). On the gold
 * branch: a 7 g gold barcode. The gold rate is set (22K = 300), so Gold has a value too.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BalanceSheetMetalTabsTest.php
 */
class BalanceSheetMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $goldBranch;

    private int $mixedBranch;

    private int $silver;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'BSM Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'BSM Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'BSM Silver', 'rate' => 3.5]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        // a gold rate, so Gold is worth something
        DB::table('tbl_config')->where('id', 1)->update(['metal_rate' => 300]);
        MetalRates::set('22', 300);

        $gold = $this->row('tbl_item', ['item_code' => 'BSM-GOLD', 'description' => 'BSM gold', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'metal_type_id' => Metal::GOLD]);
        $silver = $this->row('tbl_item', ['item_code' => 'BSM-SILVER', 'description' => 'BSM silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 1, 'metal_type_id' => $this->silver]);
        $silverLoose = $this->row('tbl_item', ['item_code' => 'BSM-SILVER-NB', 'description' => 'BSM loose silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'metal_type_id' => $this->silver]);

        foreach ([[$gold, 'BSM-BC-G', 12, 11, $this->mixedBranch], [$silver, 'BSM-BC-S', 21, 20, $this->mixedBranch], [$gold, 'BSM-BC-G2', 8, 7, $this->goldBranch]] as [$item, $barcode, $gweight, $pweight, $branch]) {
            $this->row('tbl_item_barcode', ['barcode' => $barcode, 'item_id' => $item, 'gweight' => $gweight, 'pweight' => $pweight, 'available' => 0, 'layaway' => 0, 'in_type' => 4, 'in_ref_id' => 0, 'branch' => $branch]);
        }
        $this->row('tbl_item_nonbarcode', ['item_id' => $silverLoose, 'rem_qty' => 1, 'rem_gweight' => 5.5, 'rem_pweight' => 5, 'branch' => $this->mixedBranch]);

        // a supplier owed 30 g of gold and 70 g of silver (Unfix purchase)
        $party = $this->row('tbl_party', ['party_name' => 'BSM Party', 'contact_number' => 'BSM-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->mixedBranch]);
        $bill = $this->row('tbl_bill', ['billtype' => 1, 'date' => '2026-03-01', 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 100, 'totalgweight' => 100, 'branch' => $this->mixedBranch]);
        foreach ([[$gold, 30], [$silver, 70]] as [$item, $pweight]) {
            $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $item, 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->mixedBranch]);
        }

        // a customer with a silver debit opening of 4 g
        $this->row('tbl_party', ['party_name' => 'BSM Opened', 'contact_number' => 'BSM-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->mixedBranch,
            'metal_opening_balance' => 4, 'metal_opening_creditdebit' => 1, 'metal_opening_metal_type_id' => $this->silver]);

        // a Metal Opening of 3 g gold + 6 g silver gross
        $opening = $this->row('tbl_opening', ['date' => '2026-03-02', 'totalgweight' => 9, 'branch' => $this->mixedBranch]);
        foreach ([[$gold, 3], [$silver, 6]] as [$item, $gweight]) {
            $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $item, 'gweight' => $gweight, 'pweight' => $gweight, 'branch' => $this->mixedBranch]);
        }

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

    private function silverKey(): string
    {
        return 'metal-'.$this->silver;
    }

    private function w(float $v): string
    {
        return number_format($v, (int) cfg('weight_accuracy'));
    }

    private function a(float $v): string
    {
        return number_format($v, (int) cfg('amount_accuracy'));
    }

    // ------------------------------------------------------------------ MetalPosition

    public function test_the_metal_figures_are_split_by_metal(): void
    {
        $stock = MetalPosition::stock($this->mixedBranch);
        $this->assertEqualsWithDelta(11, $stock[Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(25, $stock[$this->silver], 1e-9);

        $parties = DB::table('tbl_party')->where('branch', $this->mixedBranch)->pluck('id');
        $balances = MetalPosition::partyBalances($parties, null);
        $this->assertEqualsWithDelta(-30, $balances[Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(-66, $balances[$this->silver], 1e-9);

        $this->assertEqualsWithDelta(3, MetalPosition::metalOpenings($this->mixedBranch)[Metal::GOLD], 1e-9);
        $this->assertEqualsWithDelta(6, MetalPosition::metalOpenings($this->mixedBranch)[$this->silver], 1e-9);
        $this->assertEqualsWithDelta(4, MetalPosition::partyOpenings($this->mixedBranch)[$this->silver], 1e-9);
        $this->assertEqualsWithDelta(0, MetalPosition::partyOpenings($this->mixedBranch)[Metal::GOLD], 1e-9);

        // silver: pure grams × its own rate; gold: the gram rate of the legacy rate box
        $this->assertEqualsWithDelta(25 * 3.5, MetalPosition::value($this->silver, 25), 1e-9);
        $this->assertSame(3.5, MetalPosition::rates($this->silver)['grate']);
        $this->assertGreaterThan(0, MetalPosition::rates(Metal::GOLD)['grate']);
        $this->assertEqualsWithDelta(11 * MetalPosition::rates(Metal::GOLD)['grate'], MetalPosition::value(Metal::GOLD, 11), 1e-9);
        $this->assertEqualsWithDelta(MetalPosition::value(Metal::GOLD, 11) + 25 * 3.5, MetalPosition::totalValue($stock), 1e-9);
    }

    // ------------------------------------------------------------------ Company Balance Sheet

    public function test_the_classic_company_balance_sheet_has_a_tab_per_metal(): void
    {
        $all = $this->actingAs($this->admin)->get('/companybalancesheet')->assertOk()
            ->assertSee('metal-tabs', false)
            ->assertSee('metal='.$this->silverKey(), false)
            ->assertSee('Metal Rates');
        $table = $this->table($all->getContent(), 'id="table"');
        // no grams on "All metals": the metal column is money
        $this->assertStringNotContainsString('<b>g</b>', $table);
        $this->assertStringContainsString('Metal Value', $table);
        $this->assertStringContainsString($this->a(MetalPosition::value(Metal::GOLD, 11) + 25 * 3.5), $table);

        $silver = $this->actingAs($this->admin)->get('/companybalancesheet?metal='.$this->silverKey())->assertOk()
            ->assertSee('Company Balance Sheet — BSM Silver');
        $table = $this->table($silver->getContent(), 'id="table"');
        $this->assertStringContainsString($this->w(25).' <b>g</b>', $table);
        $this->assertStringContainsString($this->w(-66).' <b>g</b>', $table);
        // never the gold grams
        $this->assertStringNotContainsString($this->w(11).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-30).' <b>g</b>', $table);
        // the total (25 − 66) and its value at 3.5 per gram
        $silver->assertSee($this->a(-143.5), false);

        // a branch trading Gold only: no tabs, its gold stock as before
        $this->admin->branch = $this->goldBranch;
        $gold = $this->actingAs($this->admin)->get('/companybalancesheet')->assertOk()->assertDontSee('metal-tabs', false);
        $this->assertStringContainsString($this->w(7).' <b>g</b>', $this->table($gold->getContent(), 'id="table"'));
    }

    public function test_the_filament_company_balance_sheet_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $all = Livewire::actingAs($this->admin)->test(CompanyBalanceSheet::class)
            ->assertSee('metal='.$this->silverKey(), false)
            ->assertSee('Metal Rates');
        $report = $all->instance()->report();
        $this->assertTrue($report['totals']['all']);
        foreach ($report['rows'] as $row) {
            $this->assertStringNotContainsString('<b>g</b>', $row['metal']);
        }
        $this->assertStringStartsWith($this->a(MetalPosition::value(Metal::GOLD, 11) + 25 * 3.5).' ', $report['rows'][0]['metal']);
        $this->assertStringStartsWith($this->a(MetalPosition::value(Metal::GOLD, -19) - 41 * 3.5).' ', $report['totals']['metal']);

        $silver = Livewire::withQueryParams(['metal' => $this->silverKey()])->actingAs($this->admin)->test(CompanyBalanceSheet::class)
            ->assertSee('Company Balance Sheet — BSM Silver')
            ->assertSee('Metal Rate — BSM Silver');
        $report = $silver->instance()->report();
        $this->assertSame($this->w(25).' <b>g</b>', $report['rows'][0]['metal']);
        $this->assertSame($this->w(-66).' <b>g</b>', $report['rows'][1]['metal']);
        $this->assertStringStartsWith($this->a(-143.5).' ', $report['totals']['value']);
        $this->assertSame(3.5, $silver->instance()->valuation()['grate']);
        $this->assertStringContainsString('metal='.$this->silverKey(), $silver->instance()->printUrl());

        $gold = Livewire::withQueryParams(['metal' => 'gold'])->actingAs($this->admin)->test(CompanyBalanceSheet::class);
        $report = $gold->instance()->report();
        $this->assertSame($this->w(11).' <b>g</b>', $report['rows'][0]['metal']);
        $this->assertSame($this->w(-30).' <b>g</b>', $report['rows'][1]['metal']);

        // a branch trading Gold only: no tabs, the page as before
        $this->admin->branch = $this->goldBranch;
        $one = Livewire::withQueryParams([])->actingAs($this->admin)->test(CompanyBalanceSheet::class)->assertDontSee('metal='.$this->silverKey(), false);
        $this->assertSame('Company Balance Sheet', $one->instance()->getTitle());
        $this->assertSame($this->w(7).' <b>g</b>', $one->instance()->report()['rows'][0]['metal']);
    }

    // ------------------------------------------------------------------ Metal & Currency Position

    public function test_the_classic_metal_and_currency_position_has_a_tab_per_metal(): void
    {
        $all = $this->actingAs($this->admin)->get('/profitandlosssheet')->assertOk()->assertSee('metal='.$this->silverKey(), false);
        $this->assertStringNotContainsString('<b>g</b>', $this->table($all->getContent(), 'id="table"'));

        $silver = $this->actingAs($this->admin)->get('/profitandlosssheet?metal='.$this->silverKey())->assertOk()
            ->assertSee('Metal &amp; Currency Position — BSM Silver', false);
        $table = $this->table($silver->getContent(), 'id="table"');
        // Metal Opening 6, Party Opening 4, Metal Stock 25, Party Balance −66
        foreach ([6, 4, 25, -66] as $grams) {
            $this->assertStringContainsString($this->w($grams).' <b>g</b>', $table);
        }
        $this->assertStringNotContainsString($this->w(11).' <b>g</b>', $table);
        // total −6 + 4 + 25 + 66 = 89 g, worth 89 × 3.5
        $silver->assertSee($this->a(89 * 3.5), false);
    }

    public function test_the_filament_metal_and_currency_position_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $silver = Livewire::withQueryParams(['metal' => $this->silverKey()])->actingAs($this->admin)->test(ProfitAndLossSheet::class)
            ->assertSee('Metal & Currency Position — BSM Silver');
        $rows = $silver->instance()->report()['rows'];
        $this->assertSame(['Metal Opening', 'Party Opening', 'Account Opening', 'Metal Stock', 'Party Balance', 'Account Balance'], array_column($rows, 'type'));
        $this->assertSame([$this->w(6), $this->w(4), $this->w(0), $this->w(25), $this->w(-66), $this->w(0)], array_map(fn ($m) => strtok($m, ' '), array_column($rows, 'metal')));
        $this->assertStringStartsWith($this->a(89 * 3.5).' ', $silver->instance()->report()['totals']['value']);

        $gold = Livewire::withQueryParams(['metal' => 'gold'])->actingAs($this->admin)->test(ProfitAndLossSheet::class);
        $totals = $gold->instance()->report()['totals'];
        // −3 + 0 + 11 + 30
        $this->assertStringStartsWith($this->a(38).' ', $totals['metal']);

        $all = Livewire::withQueryParams(['metal' => 'all'])->actingAs($this->admin)->test(ProfitAndLossSheet::class);
        $report = $all->instance()->report();
        foreach ($report['rows'] as $row) {
            $this->assertStringNotContainsString('<b>g</b>', $row['metal']);
        }
        // the value of every metal added up = gold's value + silver's
        $this->assertStringStartsWith($this->a(MetalPosition::value(Metal::GOLD, 38) + 89 * 3.5).' ', $report['totals']['metal']);
    }

    // ------------------------------------------------------------------ Balance Sheet (an admin of every branch)

    public function test_the_classic_balance_sheet_has_a_tab_per_metal(): void
    {
        $this->admin->branch = 0;

        $all = $this->actingAs($this->admin)->get('/balancesheet1')->assertOk()->assertSee('metal='.$this->silverKey(), false);
        $table = $this->table($all->getContent(), 'id="partnersandequities"');
        $this->assertStringNotContainsString('<b>g</b>', $table);
        $this->assertStringNotContainsString(' g</b>', $table);
        $this->assertStringContainsString('Metal Value', $table);

        $silver = $this->actingAs($this->admin)->get('/balancesheet1?metal='.$this->silverKey())->assertOk()->assertSee('Balance Sheet — BSM Silver');
        $table = $this->table($silver->getContent(), 'id="partnersandequities"');
        // Metal Stock: the silver barcode (the loose silver has no document behind it); Party Balance −66
        $this->assertStringContainsString($this->w(20).' <b>g</b>', $table);
        $this->assertStringContainsString($this->w(-66).' <b>g</b>', $table);
        $this->assertStringNotContainsString($this->w(-30).' <b>g</b>', $table);
    }

    public function test_the_filament_balance_sheet_has_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin->branch = 0;

        $silver = Livewire::withQueryParams(['metal' => $this->silverKey()])->actingAs($this->admin)->test(BalanceSheet::class)
            ->assertSee('Balance Sheet — BSM Silver');
        $rows = collect($silver->instance()->build(null, null))->keyBy(fn ($r) => strip_tags($r['type']));
        $this->assertSame($this->w(20).' <b>g</b>', $rows['Metal Stock']['metal']);
        $this->assertSame($this->w(-66).' <b>g</b>', $rows['Party Balance']['metal']);
        $this->assertStringContainsString('metal='.$this->silverKey(), $silver->instance()->printUrl());

        $all = Livewire::withQueryParams(['metal' => 'all'])->actingAs($this->admin)->test(BalanceSheet::class)->assertSee('Metal Value');
        foreach ($all->instance()->build(null, null) as $row) {
            $this->assertStringNotContainsString('<b>g</b>', $row['metal']);
        }

        // the currency column is the same on every tab
        $gold = Livewire::withQueryParams(['metal' => 'gold'])->actingAs($this->admin)->test(BalanceSheet::class);
        $this->assertSame(array_column($all->instance()->build(null, null), 'currency'), array_column($gold->instance()->build(null, null), 'currency'));
    }

    // ------------------------------------------------------------------ helpers

    /** One table of a Classic page (from its id attribute to its </table>), without the layout's modals. */
    private function table(string $html, string $id): string
    {
        $start = strpos($html, $id);
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
