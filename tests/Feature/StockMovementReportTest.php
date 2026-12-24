<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\StockMovement;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\StockMovementReport;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * App\Services\StockMovementReport and its two pages (Classic /stockmovement, Filament Reports\StockMovement).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/StockMovementReportTest.php
 *
 * The fixture items belong to a metal type of their own, so a report of that metal holds exactly the fixture.
 */
class StockMovementReportTest extends TestCase
{
    protected User $admin;

    protected int $party = 0;

    protected int $metal = 0;

    protected int $category = 0;

    /** a barcoded 21K item and a non-barcoded 18K item */
    protected int $ring = 0;

    protected int $chain = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic page, whatever the local setting
        app(SiteConfig::class)->refresh();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->admin->branch = 0; // sees every branch
        $this->actingAs($this->admin);

        $this->party = (int) DB::table('tbl_party')->min('id');
        $this->metal = (int) DB::table('tbl_metal_type')->insertGetId(['name' => 'SMTest'.uniqid(), 'rate' => 0]);
        Metal::flush();
        $this->category = (int) DB::table('tbl_item_category')->insertGetId(['name' => 'SM Chains']);

        $this->ring = $this->item('SMRING', '21', 0.875, 1);
        $this->chain = $this->item('SMCHAIN', '18', 0.75, 2, $this->category);

        // the ring: 10 g gross with 2 g of stones, 8 g net, 7 g pure; bought 10 Jan, sold 5 Feb
        [$bill, $line] = $this->bill($this->ring, '2026-01-10', 1, 10, 2, 7);
        $piece = (int) DB::table('tbl_item_barcode')->insertGetId([
            'in_type' => 1, 'in_ref_id' => $bill, 'in_ref_details_id' => $line, 'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $this->ring, 'barcode' => 'SM'.random_int(100000, 999999), 'description' => 'Ring', 'purity' => 0.875,
            'gweight' => 10, 'gweighttag' => 10, 'remarks' => '', 'pweight' => 7, 'stone_weight' => 2, 'unitmaking' => 0, 'branch' => 1,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ]);
        $sale = $this->sale($this->ring, '2026-02-05', 1, 10, 2, 7, $piece);
        DB::table('tbl_item_barcode')->where('id', $piece)->update(['out_type' => 2, 'out_ref_id' => $sale, 'available' => 1]);

        // the chain: 5 pcs, 100 g with 20 g of stones (60 g pure) bought 20 Jan; 2 pcs, 30 g with 6 g of stones sold 10 Feb
        $this->bill($this->chain, '2026-01-20', 5, 100, 20, 60);
        $this->sale($this->chain, '2026-02-10', 2, 30, 6, 18);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    protected function item(string $prefix, string $karat, float $purity, int $barcodeable, ?int $category = null): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => $karat, 'item_code' => $prefix.uniqid(), 'description' => 'Movement test '.$prefix, 'standard_purity' => $purity,
            'actual_purity' => $purity, 'barcodeable' => $barcodeable, 'taxable' => 1, 'metal_type_id' => $this->metal, 'category_id' => $category,
        ]);
    }

    protected function header(string $table, array $row): int
    {
        $id = (int) DB::table($table)->max('id') + 1; // the legacy numbers its documents itself
        DB::table($table)->insert(['id' => $id, 'exchangerate' => 1, 'party' => $this->party, 'currency' => 1, 'branch' => 1, 'creator' => $this->admin->userid] + $row);

        return $id;
    }

    /** @return array{0: int, 1: int} bill id, line id */
    protected function bill(int $item, string $date, int $qty, float $gross, float $stone, float $pure): array
    {
        $bill = $this->header('tbl_bill', ['billtype' => 2, 'billrefnumber' => 'SM-B-'.uniqid(), 'metalozrate' => 2400, 'date' => $date]);

        return [$bill, (int) DB::table('tbl_bill_details')->insertGetId([
            'bill_id' => $bill, 'item_id' => $item, 'description' => 'x', 'quantity' => $qty, 'gweight' => $gross, 'stone_weight' => $stone,
            'pweight' => $pure, 'subtotal' => $pure * 100, 'branch' => 1,
        ])];
    }

    protected function sale(int $item, string $date, int $qty, float $gross, float $stone, float $pure, int $piece = 0): int
    {
        $invoice = $this->header('tbl_invoice', ['invoicetype' => 2, 'invoicerefnumber' => 'SM-I-'.uniqid(), 'date' => $date]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $invoice, 'item_id' => $item, 'item_details_id' => $piece, 'description' => 'x', 'quantity' => $qty,
            'gweight' => $gross, 'stone_weight' => $stone, 'pweight' => $pure, 'subtotal' => $pure * 110, 'branch' => 1,
        ]);

        return $invoice;
    }

    protected function report(array $options = []): array
    {
        $o = $options + ['from' => '2026-02-01', 'to' => '2026-02-28', 'branch' => null, 'metal' => $this->metal, 'group' => null, 'kind' => null];

        return app()->make(StockMovementReport::class)->build($o['from'], $o['to'], $o['branch'], $o['metal'], $o['group'], $o['kind']);
    }

    /** @param  list<float|int>  $expected  pcs, gross, stone, net, pure */
    protected function assertBucket(array $expected, array $bucket): void
    {
        foreach (array_combine(['qty', 'gweight', 'sweight', 'nweight', 'pweight'], $expected) as $metric => $value) {
            $this->assertEqualsWithDelta($value, $bucket[$metric], 0.0001, $metric);
        }
    }

    // ------------------------------------------------------------------ tests

    public function test_gross_stone_net_and_pure_weight_move_from_opening_to_closing_per_karat(): void
    {
        $report = $this->report();
        [$chain, $ring] = $report['metals'][0]['lines'];

        $this->assertSame(['18K', '21K'], [$chain['label'], $ring['label']]);

        $this->assertBucket([1, 10, 2, 8, 7], $ring['opening']);
        $this->assertBucket([0, 0, 0, 0, 0], $ring['in']);
        $this->assertBucket([1, 10, 2, 8, 7], $ring['out']);
        $this->assertBucket([0, 0, 0, 0, 0], $ring['closing']);

        $this->assertBucket([5, 100, 20, 80, 60], $chain['opening']);
        $this->assertBucket([2, 30, 6, 24, 18], $chain['out']);
        $this->assertBucket([3, 70, 14, 56, 42], $chain['closing']);

        $this->assertBucket([6, 110, 22, 88, 67], $report['totals']['opening']);
        $this->assertBucket([3, 70, 14, 56, 42], $report['totals']['closing']);

        // the month they were bought: everything is Inward
        $january = $this->report(['from' => '2026-01-01', 'to' => '2026-01-31'])['totals'];
        $this->assertBucket([0, 0, 0, 0, 0], $january['opening']);
        $this->assertBucket([6, 110, 22, 88, 67], $january['in']);
        $this->assertBucket([6, 110, 22, 88, 67], $january['closing']);
    }

    public function test_the_groupings_and_the_kind_and_branch_filters(): void
    {
        $labels = fn (array $report): array => array_column($report['metals'][0]['lines'] ?? [], 'label');

        $this->assertSame(['SM Chains', 'No category'], $labels($this->report(['group' => 'category'])));
        $this->assertSame(
            DB::table('tbl_item')->whereIn('id', [$this->chain, $this->ring])->orderBy('item_code')->pluck('item_code')->all(),
            $labels($this->report(['group' => 'item'])),
        );
        $this->assertSame(['21K'], $labels($this->report(['kind' => 'barcoded'])));
        $this->assertSame(['18K'], $labels($this->report(['kind' => 'nonbarcoded'])));
        $this->assertSame([], $this->report(['branch' => 2])['metals']);
    }

    public function test_the_stones_of_a_piece_follow_it_to_another_branch(): void
    {
        $piece = (array) DB::table('tbl_item_barcode')->where('item_id', $this->ring)->first();
        $transfer = (int) DB::table('tbl_transfer_metal')->insertGetId([
            'date' => '2026-02-05', 'type' => 1, 'item_id' => $this->ring, 'item_details_id' => $piece['id'], 'from_branch' => 1, 'to_branch' => 2,
            'quantity' => 1, 'gweight' => 10, 'pweight' => 7, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_item_barcode')->where('id', $piece['id'])->update(['out_type' => 5, 'out_ref_id' => $transfer]);
        DB::table('tbl_item_barcode')->insert(['id' => null, 'in_type' => 5, 'in_ref_id' => $transfer, 'out_type' => 0, 'out_ref_id' => 0, 'available' => 0, 'branch' => 2] + $piece);

        $this->assertBucket([1, 10, 2, 8, 7], $this->report(['kind' => 'barcoded', 'branch' => 1])['totals']['out']);
        $this->assertBucket([1, 10, 2, 8, 7], $this->report(['kind' => 'barcoded', 'branch' => 2])['totals']['in']);
        // every branch: internal, so neither Inward nor Outward
        $all = $this->report(['kind' => 'barcoded'])['totals'];
        $this->assertBucket([0, 0, 0, 0, 0], $all['in']);
        $this->assertBucket([0, 0, 0, 0, 0], $all['out']);
        $this->assertBucket([1, 10, 2, 8, 7], $all['closing']);
    }

    public function test_the_grand_total_has_no_grams_when_several_metals_are_listed(): void
    {
        DB::table('tbl_item')->where('id', $this->chain)->update(['metal_type_id' => Metal::GOLD]);

        $grand = collect(StockMovementReport::lines($this->report(['metal' => null])))->firstWhere('kind', 'grand_total');

        $this->assertNull($grand['closing_gweight']);
        $this->assertNull($grand['closing_pweight']);
        $this->assertNotNull($grand['closing_qty']);
        $this->assertNotNull(collect(StockMovementReport::lines($this->report()))->firstWhere('kind', 'grand_total')['closing_pweight']);
    }

    public function test_the_classic_page(): void
    {
        $query = ['period' => 'custom', 'fromdate' => '01/02/2026', 'todate' => '28/02/2026', 'metal' => $this->metal];

        $response = $this->get('/stockmovement?'.http_build_query($query))->assertOk()
            ->assertSeeInOrder(['Opening', 'Inward', 'Outward', 'Closing', '18K', '80.000', '56.000', '42.000', 'GRAND TOTAL']);

        // a karat opens its Stock Ledger for the same period
        preg_match('~href="([^"]*/stockledger\?[^"]*karat=18[^"]*)"~', (string) $response->getContent(), $link);
        $this->get(html_entity_decode($link[1]))->assertOk()
            ->assertSee('detail_item='.$this->chain, false)
            ->assertDontSee('barcode='.DB::table('tbl_item_barcode')->where('item_id', $this->ring)->value('barcode'), false);
    }

    public function test_the_filament_page(): void
    {
        $this->get(StockMovement::getUrl())->assertOk()->assertSee('Stock Movement');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(StockMovement::class, ['filters' => ['period' => 'custom', 'fromdate' => '2026-02-01', 'todate' => '2026-02-28', 'metal' => $this->metal]])
            ->assertOk()
            ->assertSeeInOrder(['Opening', 'Inward', 'Outward', 'Closing', '18K', '56.000', '42.000', 'GRAND TOTAL'])
            ->set('filters.group', 'category')
            ->assertSee('SM Chains')
            ->callAction('exportXlsx')
            ->assertFileDownloaded();
    }

    public function test_it_is_open_to_a_role_with_the_items_page_only(): void
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'SM test '.uniqid(), 'allowedurls' => 'stockaging.php']);
        $clerk = $this->admin->replicate();
        $clerk->userid = $this->admin->userid;
        $clerk->role = $role;
        $clerk->branch = 1;
        $this->actingAs($clerk);

        $this->get('/stockmovement')->assertRedirect('/');
        $this->get(StockMovement::getUrl())->assertForbidden();

        DB::table('tbl_role')->where('id', $role)->update(['allowedurls' => 'viewitems.php']);
        LegacyAccess::flush();

        $this->get('/stockmovement')->assertOk();
        $this->get(StockMovement::getUrl())->assertOk();
    }
}
