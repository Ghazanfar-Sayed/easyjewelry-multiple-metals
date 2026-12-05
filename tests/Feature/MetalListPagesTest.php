<?php

namespace Tests\Feature;

use App\Filament\Pages\Fixings\SalesFixings3;
use App\Filament\Resources\ExchangeMetals\Pages\ListExchangeMetals;
use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\SoldMetalFixings\Pages\ListSoldMetalFixings;
use App\Filament\Resources\SoldMetalFixings\Tables\SalesFixingStats;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Models\ExchangeMetal;
use App\Models\FixMetal;
use App\Models\TransactionMetalMain;
use App\Models\User;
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
 * The metal document lists with the metal types, on both UIs: Metal Transactions, Metal Fixings and
 * Metal Exchanges (a Metal column, a Metal filter, each metal with its own weights) and the Sales
 * Fixings figures (one metal at a time, App\Support\SalesFixingMetal).
 *
 * A branch of its own trading Gold and "MLP Silver", a gold and a silver item. The admin acts with
 * that branch as his own. The sales documents are dated March 2031, out of the way of any real data.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalListPagesTest.php
 */
class MetalListPagesTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $goldBranch;

    private int $silver;

    private int $party;

    /** @var array<string, int> item ids: gold, silver */
    private array $item = [];

    private User $admin;

    private int $w;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'MLP Mixed Branch']);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MLP Gold Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MLP Silver', 'rate' => 3.5]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'MLP-GOLD', 'description' => 'MLP gold', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'MLP-SILVER', 'description' => 'MLP silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'metal_type_id' => $this->silver]),
        ];
        $this->party = $this->row('tbl_party', ['party_name' => 'MLP Party', 'branch' => $this->branch]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;

        $this->w = (int) cfg('weight_accuracy');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Metal Transactions

    /** A mixed voucher (gold 11.111 g / silver 22.222 g gross) and a gold-only one (5.555 g). */
    private function transactions(): array
    {
        $mixed = $this->row('tbl_transaction_metal_main', ['transactionrefnumber' => 'MLP-T-MIX', 'type' => 1, 'date' => '2026-03-01', 'party' => $this->party, 'branch' => $this->branch]);
        $gold = $this->row('tbl_transaction_metal_main', ['transactionrefnumber' => 'MLP-T-GOLD', 'type' => 2, 'date' => '2026-03-02', 'party' => $this->party, 'branch' => $this->branch]);

        foreach ([[$mixed, 'gold', 1, 11.111, 10.101], [$mixed, 'silver', 2, 22.222, 20.202], [$gold, 'gold', 1, 5.555, 5.05]] as [$id, $item, $qty, $g, $p]) {
            $this->row('tbl_transaction_metal', ['transaction_metal_id' => $id, 'item_id' => $this->item[$item], 'quantity' => $qty, 'gweight' => $g, 'pweight' => $p, 'branch' => $this->branch, 'date' => '2026-03-01', 'party' => $this->party]);
        }

        return [$mixed, $gold];
    }

    public function test_the_classic_metal_transactions_show_each_metal_and_filter(): void
    {
        $this->transactions();

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewtransactionsm')->assertOk()
            ->assertSee('id="listmetal"', false)->getContent());
        $this->assertStringContainsString('<th>Metal</th>', $table);
        $this->assertStringContainsString('<td>Gold · MLP Silver</td>', $table);
        $this->assertStringContainsString('Gold '.$this->g(11.111), $table);
        $this->assertStringContainsString('MLP Silver '.$this->g(22.222), $table);
        $this->assertStringContainsString('MLP-T-GOLD', $table);

        // Silver: the mixed voucher only, with its silver part only
        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewtransactionsm?metal='.$this->silver)->assertOk()->getContent());
        $this->assertStringContainsString('MLP-T-MIX', $table);
        $this->assertStringNotContainsString('MLP-T-GOLD', $table);
        $this->assertStringContainsString('<td>MLP Silver</td>', $table);
        $this->assertStringContainsString($this->g(22.222), $table);
        $this->assertStringContainsString($this->g(20.202), $table);
        $this->assertStringNotContainsString(number_format(11.111, $this->w), $table);

        // Gold: both vouchers, the mixed one with its gold part only
        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewtransactionsm?metal='.Metal::GOLD)->assertOk()->getContent());
        $this->assertStringContainsString('MLP-T-GOLD', $table);
        $this->assertStringContainsString($this->g(11.111), $table);
        $this->assertStringNotContainsString(number_format(22.222, $this->w), $table);
    }

    public function test_the_filament_metal_transactions_show_each_metal_and_filter(): void
    {
        [$mixedId, $goldId] = $this->transactions();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $mixed = TransactionMetalMain::findOrFail($mixedId);
        $gold = TransactionMetalMain::findOrFail($goldId);

        Livewire::actingAs($this->admin)
            ->test(ListTransactionMetals::class)
            ->assertTableColumnExists('metal')
            ->assertTableColumnStateSet('metal', 'Gold · MLP Silver', $mixed)
            ->assertTableColumnStateSet('metal', 'Gold', $gold)
            ->assertSee(number_format(22.222, $this->w))
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$mixed])
            ->assertCanNotSeeTableRecords([$gold])
            ->assertTableColumnStateSet('metal', 'MLP Silver', $mixed)
            ->assertSee(number_format(22.222, $this->w))
            ->assertDontSee(number_format(11.111, $this->w))
            ->filterTable('metal', Metal::GOLD)
            ->assertCanSeeTableRecords([$mixed, $gold])
            ->assertDontSee(number_format(22.222, $this->w));
    }

    public function test_a_single_metal_branch_shows_no_metal_column(): void
    {
        $this->admin->branch = $this->goldBranch;

        $this->actingAs($this->admin)->get('/viewtransactionsm')->assertOk()
            ->assertDontSee('id="listmetal"', false)->assertDontSee('<th>Metal</th>', false);
        $this->actingAs($this->admin)->get('/viewfixings')->assertOk()->assertDontSee('<th>Metal</th>', false);
        $this->actingAs($this->admin)->get('/viewexchangesem')->assertOk()->assertDontSee('<th>Metal</th>', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(ListTransactionMetals::class)->assertTableColumnHidden('metal');
    }

    // ------------------------------------------------------------------ Metal Fixings

    /** A gold fixing (3.333 g) and a silver one (7.777 g). */
    private function fixings(): array
    {
        $base = ['type' => 0, 'date' => '2026-03-05', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->branch];

        return [
            $this->row('tbl_fix_metal', $base + ['fixingrefnumber' => 'MLP-F-G', 'pweight' => 3.333, 'amount' => 100, 'metal_type_id' => Metal::GOLD]),
            $this->row('tbl_fix_metal', $base + ['fixingrefnumber' => 'MLP-F-S', 'pweight' => 7.777, 'amount' => 50, 'metal_type_id' => $this->silver]),
        ];
    }

    public function test_the_metal_fixings_show_their_metal_and_filter_on_both_uis(): void
    {
        [$goldId, $silverId] = $this->fixings();

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewfixings')->assertOk()->getContent());
        $this->assertStringContainsString('<th>Metal</th>', $table);
        $this->assertStringContainsString('<td>MLP Silver</td>', $table);
        $this->assertStringContainsString('MLP-F-G', $table);

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewfixings?metal='.$this->silver)->assertOk()->getContent());
        $this->assertStringContainsString('MLP-F-S', $table);
        $this->assertStringNotContainsString('MLP-F-G', $table);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $gold = FixMetal::findOrFail($goldId);
        $silver = FixMetal::findOrFail($silverId);

        Livewire::actingAs($this->admin)
            ->test(ListFixMetals::class)
            ->assertTableColumnStateSet('metal', 'Gold', $gold)
            ->assertTableColumnStateSet('metal', 'MLP Silver', $silver)
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$silver])
            ->assertCanNotSeeTableRecords([$gold]);
    }

    // ------------------------------------------------------------------ Metal Exchanges

    /** One exchange: gold out 9.001 g pure / in 10.002 g (+1.001), silver out 18.003 g (-18.003). */
    private function exchange(): int
    {
        $id = $this->row('tbl_exchange_metal', ['date' => '2026-03-06', 'memo' => 'MLP exchange', 'party' => $this->party, 'branch' => $this->branch]);

        foreach ([['gold', 1, 10, 9.001], ['gold', 2, 12, 10.002], ['silver', 1, 20, 18.003]] as [$item, $type, $g, $p]) {
            $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $id, 'item_id' => $this->item[$item], 'type' => $type, 'quantity' => 1, 'gweight' => $g, 'pweight' => $p, 'branch' => $this->branch]);
        }

        return $id;
    }

    public function test_the_classic_metal_exchanges_show_the_difference_per_metal(): void
    {
        $this->exchange();
        $plus = '+'.number_format(1.001, $this->w).' g';
        $minus = number_format(-18.003, $this->w).' g';

        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewexchangesem')->assertOk()->getContent());
        $this->assertStringContainsString('<td>Gold · MLP Silver</td>', $table);
        $this->assertStringContainsString('Gold '.$plus, $table);
        $this->assertStringContainsString('MLP Silver '.$minus, $table);

        // Silver: the silver part only, one difference
        $table = $this->table((string) $this->actingAs($this->admin)->get('/viewexchangesem?metal='.$this->silver)->assertOk()->getContent());
        $this->assertStringContainsString($minus, $table);
        $this->assertStringNotContainsString($plus, $table);
        $this->assertStringContainsString($this->g(18.003), $table);
    }

    public function test_the_filament_metal_exchanges_show_the_difference_per_metal(): void
    {
        $exchange = ExchangeMetal::findOrFail($this->exchange());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $plus = '+'.number_format(1.001, $this->w).' g';
        $minus = number_format(-18.003, $this->w).' g';

        Livewire::actingAs($this->admin)
            ->test(ListExchangeMetals::class)
            ->assertTableColumnStateSet('metal', 'Gold · MLP Silver', $exchange)
            ->assertTableColumnStateSet('pure_diff', ['Gold '.$plus, 'MLP Silver '.$minus], $exchange)
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$exchange])
            ->assertTableColumnStateSet('pure_diff', $minus, $exchange)
            ->filterTable('metal', Metal::GOLD)
            ->assertTableColumnStateSet('pure_diff', $plus, $exchange);
    }

    // ------------------------------------------------------------------ Sales Fixings

    /**
     * March 2031 on $branch: an invoice (1000, 30 g pure) of a gold line (700, 10 g) and a silver line
     * (300, 20 g); a bill (200, 5 g) of a silver line; fixings: gold 2 g / 90, silver 4 g / 40.
     */
    private function salesDocuments(int $branch): void
    {
        $invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'branch' => $branch, 'date' => '2031-03-10', 'subtotal' => 1000, 'exchangerate' => 1, 'totalpweight' => 30, 'party' => $this->party]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['gold'], 'pweight' => 10, 'gweight' => 11, 'subtotal' => 700, 'branch' => $branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['silver'], 'pweight' => 20, 'gweight' => 21, 'subtotal' => 300, 'branch' => $branch]);

        $bill = $this->row('tbl_bill', ['billtype' => 2, 'branch' => $branch, 'date' => '2031-03-11', 'subtotal' => 200, 'exchangerate' => 1, 'totalpweight' => 5, 'party' => $this->party]);
        $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $this->item['silver'], 'pweight' => 5, 'gweight' => 6, 'subtotal' => 200, 'branch' => $branch]);

        $base = ['type' => 0, 'date' => '2031-03-12', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $branch];
        $this->row('tbl_fix_metal', $base + ['fixingrefnumber' => 'MLP-SF-G', 'pweight' => 2, 'amount' => 90, 'metal_type_id' => Metal::GOLD]);
        $this->row('tbl_fix_metal', $base + ['fixingrefnumber' => 'MLP-SF-S', 'pweight' => 4, 'amount' => 40, 'metal_type_id' => $this->silver]);
    }

    public function test_the_sales_fixing_stats_are_per_metal(): void
    {
        $this->markTestSkipped('Sales Fixing switched off 2026-12-05');

        // SalesFixingStats reads the legacy branches 2 and 4
        $this->salesDocuments(2);

        $gold = SalesFixingStats::compute('2031-03-01', '2031-03-31', Metal::GOLD);
        $this->assertEqualsWithDelta(700, $gold['net_sales'], 0.001);
        $this->assertEqualsWithDelta(10, $gold['net_sales_g'], 0.001);
        $this->assertEqualsWithDelta(0, $gold['net_purchase_g'], 0.001);
        $this->assertEqualsWithDelta(2, $gold['rebought_g'], 0.001);
        $this->assertEqualsWithDelta(-8, $gold['pnl_g'], 0.001);
        $this->assertEqualsWithDelta(700 - 0 - 90, $gold['net_sales_unfixed'], 0.001);

        $silver = SalesFixingStats::compute('2031-03-01', '2031-03-31', $this->silver);
        $this->assertEqualsWithDelta(300, $silver['net_sales'], 0.001);
        $this->assertEqualsWithDelta(20, $silver['net_sales_g'], 0.001);
        $this->assertEqualsWithDelta(200, $silver['net_purchase'], 0.001);
        $this->assertEqualsWithDelta(5, $silver['net_purchase_g'], 0.001);
        $this->assertEqualsWithDelta(4, $silver['rebought_g'], 0.001);
        $this->assertEqualsWithDelta(4 + 5 - 20, $silver['pnl_g'], 0.001);

        // the Filament list: the Metal filter drives the figures above it
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)
            ->test(ListSoldMetalFixings::class)
            ->filterTable('date_range', ['from' => '2031-03-01', 'until' => '2031-03-31'])
            ->assertSee(number_format(10, $this->w).' g')
            ->filterTable('metal', $this->silver)
            ->assertSee('MLP Silver')
            ->assertSee(number_format(-11, $this->w).' g');
    }

    public function test_the_sales_fixings_3_page_is_per_metal_on_both_uis(): void
    {
        $this->markTestSkipped('Sales Fixing switched off 2026-12-05');

        $this->salesDocuments($this->branch);
        $query = '/salesfixings3?branch='.$this->branch.'&fromdate=01/03/2031&todate=31/03/2031';

        // Classic: Gold by default, tabs Gold | MLP Silver
        $this->actingAs($this->admin)->get($query)->assertOk()
            ->assertSee('metal-tabs', false)
            ->assertSee($this->g(10), false)
            ->assertDontSee($this->g(20), false);

        $this->actingAs($this->admin)->get($query.'&metal=metal-'.$this->silver)->assertOk()
            ->assertSee('Sales Fixing — MLP Silver')
            ->assertSee($this->g(20), false)
            ->assertSee($this->g(5), false)
            ->assertSee('MLP-SF-S')
            ->assertDontSee('MLP-SF-G');

        // Filament: the same figures per metal
        $silver = SalesFixings3::build('2031-03-01', '2031-03-31', $this->branch, $this->silver);
        $this->assertSame($this->g(20), $silver['figures']['netsalesm']);
        $this->assertSame($this->g(5), $silver['figures']['netpurchasem']);
        $this->assertSame($this->g(4), $silver['figures']['fixing']);
        $this->assertSame($this->g(4 + 5 - 20), $silver['figures']['pnl']);
        $this->assertSame(['MLP-SF-S'], array_column($silver['rows'], 'reference'));

        $gold = SalesFixings3::build('2031-03-01', '2031-03-31', $this->branch, Metal::GOLD);
        $this->assertSame($this->g(10), $gold['figures']['netsalesm']);
        $this->assertSame($this->g(2 - 10), $gold['figures']['pnl']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::withQueryParams(['branch' => $this->branch, 'fromdate' => '2031-03-01', 'todate' => '2031-03-31', 'metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(SalesFixings3::class)
            ->assertSee('MLP Silver')
            ->assertSee('MLP-SF-S')
            ->assertDontSee('MLP-SF-G');
    }

    // ------------------------------------------------------------------ helpers

    /** A weight as the pages print it: "10.000 <b>g</b>". */
    private function g(float $grams): string
    {
        return number_format($grams, $this->w).' <b>g</b>';
    }

    /** The page's own table (id="table") of a Classic page, without the layout's modals. */
    private function table(string $html): string
    {
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the page table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
