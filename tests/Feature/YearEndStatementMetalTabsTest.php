<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\YearEndStatement;
use App\Models\User;
use App\Services\YearEndStatementService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\Metal;
use App\Support\MetalTabs;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the Year-End Statement (All metals | Gold | YEM Silver) on both UIs.
 *
 * A branch of its own trading Gold and "YEM Silver", closing on 31/12:
 *
 *   2025  a Fix bill of 150 g silver for 1,050 (no making);
 *         a Fix invoice with a gold line (10 g, 5,000 of which 1,000 making) and a silver line
 *         (100 g, 800 of which 200 making)
 *   2026  a Fix invoice of gold only (5 g, 3,000 of which 500 making) — gold-only data
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/YearEndStatementMetalTabsTest.php
 */
class YearEndStatementMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $silver;

    private User $admin;

    /** @var array<string, int> */
    private array $item = [];

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'YEM Mixed Branch', 'closing_date' => '12-31']);
        ClosingDate::instance()->refresh();
        $this->silver = $this->row('tbl_metal_type', ['name' => 'YEM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'YEM-G-'.uniqid(), 'description' => 'YEM gold', 'karat' => '24', 'standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'YEM-S-'.uniqid(), 'description' => 'YEM silver', 'karat' => '999', 'standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 2, 'metal_type_id' => $this->silver]),
        ];
        $this->party = $this->row('tbl_party', ['party_name' => 'YEM Customer', 'contact_number' => 'YEM-'.uniqid(), 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->document('tbl_bill', 'billtype', '2025-05-01', [['silver', 150, 1050, 0]]);
        $this->document('tbl_invoice', 'invoicetype', '2025-06-01', [['gold', 10, 5000, 1000], ['silver', 100, 800, 200]]);
        $this->document('tbl_invoice', 'invoicetype', '2026-02-01', [['gold', 5, 3000, 500]]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = 0;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ service

    public function test_the_tabs_are_all_metals_then_each_metal_of_the_branch(): void
    {
        $tabs = MetalTabs::make($this->branch, null, true);

        $this->assertSame(['all', 'gold', 'metal-'.$this->silver], array_keys($tabs->tabs));
        $this->assertSame(['all'], $this->forTab(2025, null)['parts']);
        $this->assertSame([$this->silver], $this->forTab(2025, 'metal-'.$this->silver)['parts']);
        $this->assertSame(['all', Metal::GOLD, $this->silver], $this->forTab(2025, 'all', true)['parts']);

        // a branch with one metal: no tabs, the whole statement as before
        $goldOnly = $this->row('tbl_branch', ['name' => 'YEM Gold Branch', 'closing_date' => '12-31']);
        $ye = app(YearEndStatementService::class)->forTab(2025, $goldOnly, MetalTabs::make($goldOnly, 'metal-'.$this->silver, true));
        $this->assertSame([null], $ye['parts']);
        $this->assertSame([Metal::GOLD], array_keys($ye['metals']));
    }

    public function test_the_silver_tab_has_its_own_grams_and_trading(): void
    {
        $silver = $this->forTab(2025, 'metal-'.$this->silver)['metals'][$this->silver];

        $this->assertSame(['physical', 'party'], array_keys($silver['sheet']['sides']));
        $this->assertSame('Physical yem silver (stock)', $silver['sheet']['sides']['physical']['label']);
        $this->assertSame('Parties\' yem silver account', $silver['sheet']['sides']['party']['label']);
        $this->assertEqualsWithDelta(['opening' => 0, 'in' => 150, 'out' => 100, 'closing' => 50],
            array_diff_key($silver['sheet']['sides']['physical'], ['label' => 1]), 1e-6);
        $this->assertEqualsWithDelta(50, $silver['sheet']['own'], 1e-6);

        // silver priced in and out: sold 100 g for 600 (800 less 200 making), bought 150 g for 1,050
        $trading = $silver['trading'];
        $this->assertEqualsWithDelta(['pure' => 100, 'amount' => 600], $trading['gold']['sales'], 1e-6);
        $this->assertEqualsWithDelta(['pure' => 150, 'amount' => 1050], $trading['gold']['purchase'], 1e-6);
        $this->assertEqualsWithDelta(['pure' => 50, 'amount' => -450], $trading['gold']['difference'], 1e-6);
        $this->assertEqualsWithDelta(200, $trading['making']['sell'], 1e-6);

        // and the gold tab only the gold: 10 g out, sold for 4,000
        $gold = $this->forTab(2025, 'gold')['metals'][Metal::GOLD];
        $this->assertEqualsWithDelta(-10, $gold['sheet']['sides']['physical']['closing'], 1e-6);
        $this->assertEqualsWithDelta(['pure' => 10, 'amount' => 4000], $gold['trading']['gold']['sales'], 1e-6);
    }

    public function test_all_metals_keeps_the_money_of_before(): void
    {
        $all = $this->forTab(2025, 'all');
        $whole = app(YearEndStatementService::class)->build(2025, $this->branch);

        // the money sections are the statement of every metal, as before
        $this->assertSame($whole['pnl'], $all['pnl']);
        $this->assertSame($whole['balance'], $all['balance']);
        $this->assertSame($whole['trading'], $all['trading']);
        $this->assertNull($all['gold']); // no grams worked out for All metals
        $this->assertNull($all['metals'][$this->silver]['sheet']);

        // the trading money by metal adds up to the total of every metal
        foreach (['sales', 'purchase', 'difference'] as $key) {
            $this->assertEqualsWithDelta($all['trading']['gold'][$key]['amount'],
                array_sum(array_map(fn ($m) => $m['trading']['gold'][$key]['amount'], $all['metals'])), 1e-6, $key);
        }
        $this->assertEqualsWithDelta(4600, $all['trading']['gold']['sales']['amount'], 1e-6);
        $this->assertEqualsWithDelta($all['trading']['making']['pnl'], array_sum(array_map(fn ($m) => $m['trading']['making']['pnl'], $all['metals'])), 1e-6);

        // rendered: the same P&L and Balance Sheet as the statement without tabs, no grams
        $html = $this->render($all);
        $old = $this->render($whole + ['parts' => [null]]);
        foreach (['ej-ye-sec ej-ye-pnl', 'ej-ye-sec ej-ye-bs'] as $section) {
            $this->assertNotSame('', $this->between($old, $section, '</table>'));
            $this->assertSame($this->between($old, $section, '</table>'), $this->between($html, $section, '</table>'), $section);
        }
        $this->assertStringContainsString('Metal margin', $html);
        $this->assertStringNotContainsString('Pure g', $html);
        $this->assertStringNotContainsString('Physical gold (stock)', $html);
        $this->assertStringNotContainsString('Own gold', $html);
    }

    public function test_the_gold_tab_on_gold_only_data_is_the_gold_section_of_before(): void
    {
        // 2026 holds gold only: the gold tab's trading is every line's, its tables those of the statement without tabs
        $tab = $this->forTab(2026, 'gold');
        $whole = app(YearEndStatementService::class)->build(2026, $this->branch, [Metal::GOLD]);

        $this->assertSame($whole['trading'], $tab['metals'][Metal::GOLD]['trading']);
        $this->assertSame($whole['gold'], $tab['metals'][Metal::GOLD]['sheet']);
        $this->assertEqualsWithDelta(['opening' => -10, 'in' => 0, 'out' => 5, 'closing' => -15],
            array_diff_key($tab['gold']['sides']['physical'], ['label' => 1]), 1e-6);

        $old = $this->render($whole + ['parts' => [null]]);
        $new = $this->render($tab);

        foreach ([['<div class="ej-ye-two">', '</p>'], ['Pure grams, as on the Gold sheet', '</table>']] as [$from, $to]) {
            $this->assertNotSame('', $this->between($old, $from, $to));
            $this->assertSame($this->between($old, $from, $to), $this->between($new, $from, $to));
        }
        foreach (['Physical gold (stock)', 'Parties&#039; gold account', 'Company\'s own gold', 'Gold (Fix)', 'Own gold (pure g)', 'Year-End Statement — Gold'] as $text) {
            $this->assertStringContainsString($text, $new, $text);
        }
    }

    // ------------------------------------------------------------------ pages

    public function test_the_classic_page_shows_the_tabs(): void
    {
        $url = '/yearendstatement?year=2025&branch='.$this->branch;

        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertSee('metal-tabs', false)
            ->assertSee('All metals')
            ->assertSee('Metal margin')
            ->assertSee('Print all metals')
            ->assertDontSee('Physical gold (stock)');

        $this->actingAs($this->admin)->get($url.'&metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Year-End Statement — YEM Silver')
            ->assertSee('Physical yem silver (stock)')
            ->assertSee('Parties&#039; yem silver account', false)
            ->assertSee('Own yem silver (pure g)')
            ->assertSee('YEM Silver (Fix)')
            ->assertDontSee('Physical gold (stock)')
            ->assertDontSee('Net profit for the year');

        // the full print: every tab, one after another
        $this->actingAs($this->admin)->get($url.'&full=1')
            ->assertOk()
            ->assertSeeInOrder(['Metal margin', 'Year-End Statement — Gold', 'Physical gold (stock)', 'Year-End Statement — YEM Silver', 'Physical yem silver (stock)'])
            ->assertDontSee('Print all metals');
    }

    public function test_the_filament_page_shows_the_tabs(): void
    {
        $filters = ['year' => 2025, 'branch' => $this->branch];

        Livewire::actingAs($this->admin)
            ->test(YearEndStatement::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('All metals')
            ->assertSee('Metal margin')
            ->assertDontSee('Physical gold (stock)');

        Livewire::actingAs($this->admin)
            ->withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(YearEndStatement::class, ['filters' => $filters])
            ->assertOk()
            ->assertSee('Year-End Statement — YEM Silver')
            ->assertSee('Physical yem silver (stock)')
            ->assertSee('YEM Silver (Fix)')
            ->assertDontSee('Physical gold (stock)');

        Livewire::actingAs($this->admin)
            ->withQueryParams(['metal' => 'gold', 'full' => 1])
            ->test(YearEndStatement::class, ['filters' => $filters])
            ->assertOk()
            ->assertSeeInOrder(['Metal margin', 'Physical gold (stock)', 'Physical yem silver (stock)']);
    }

    // ------------------------------------------------------------------ helpers

    private function forTab(int $year, ?string $tab, bool $full = false): array
    {
        BalanceCache::flush();

        return app(YearEndStatementService::class)->forTab($year, $this->branch, MetalTabs::make($this->branch, $tab, true), $full);
    }

    private function render(array $ye): string
    {
        return view('partials.year-end-statement', [
            'ye' => $ye, 'parts' => $ye['parts'], 'accuracy' => 2, 'weight' => 3, 'printedBy' => null,
            'link' => fn () => null,
        ])->render();
    }

    /** The text of $html from the first $from up to and including the next $to ('' when absent). */
    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        if ($start === false) {
            return '';
        }
        $end = strpos($html, $to, $start + strlen($from));

        return $end === false ? '' : substr($html, $start, $end + strlen($to) - $start);
    }

    /** A Fix document (invoice / bill) with lines [item, pure g, subtotal, making]. */
    private function document(string $table, string $typeColumn, string $date, array $lines): void
    {
        $sum = fn (int $i) => array_sum(array_column($lines, $i));
        $id = $this->row($table, [
            $typeColumn => 2, 'date' => $date, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $sum(2), 'subtotalmaking' => $sum(3), 'totalmaking' => $sum(3), 'total' => $sum(2),
            'totalgweight' => $sum(1), 'totalpweight' => $sum(1), 'branch' => $this->branch,
        ]);
        $key = $table === 'tbl_bill' ? 'bill_id' : 'invoice_id';
        foreach ($lines as [$item, $pure, $subtotal, $making]) {
            $this->row($table.'_details', [
                $key => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => $pure, 'pweight' => $pure,
                'subtotal' => $subtotal, 'totalmaking' => $making, 'total' => $subtotal, 'branch' => $this->branch,
            ]);
        }
    }
}
