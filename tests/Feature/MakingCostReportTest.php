<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\MakingCost;
use App\Models\User;
use App\Services\MakingCostReport;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Making Cost report (App\Services\MakingCostReport, Classic /makingcostreport, Filament
 * Reports\MakingCost): the making of the stock on hand and the making purchased, per metal.
 *
 * A branch of its own trading Gold and "MCR Silver"; the admin acts with that branch as his own, so the
 * report shows that branch only. Runs against the development MySQL database inside a transaction that
 * is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MakingCostReportTest.php
 */
class MakingCostReportTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    private int $branch;

    private int $silver;

    private int $party;

    /** @var array<string, int> */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'MCR Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MCR Silver', 'rate' => 3]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'MCR-GOLD', 'description' => 'MCR gold ring', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 1, 'metal_type_id' => Metal::GOLD]),
            'goldnb' => $this->row('tbl_item', ['item_code' => 'MCR-GOLD-NB', 'description' => 'MCR gold scrap', 'karat' => '21', 'standard_purity' => 0.875, 'actual_purity' => 0.875, 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'MCR-SILVER', 'description' => 'MCR silver ring', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 1, 'metal_type_id' => $this->silver]),
        ];

        $this->party = $this->row('tbl_party', ['party_name' => 'MCR Supplier', 'contact_number' => 'MCR-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(LegacyAccess::class, 'cache'))->setValue(null, []);

        parent::tearDown();
    }

    private function barcode(string $code, string $item, float $purity, float $gweight, float $unitmaking, int $available = 0): void
    {
        $this->row('tbl_item_barcode', [
            'barcode' => $code, 'item_id' => $this->item[$item], 'purity' => $purity, 'gweight' => $gweight, 'pweight' => round($gweight * $purity, 3),
            'unitmaking' => $unitmaking, 'available' => $available, 'layaway' => 0, 'in_type' => 1, 'branch' => $this->branch,
        ]);
    }

    private function stock(): void
    {
        $this->barcode('MCR-BC-1', 'gold', 0.916, 10, 5);      // making 50
        $this->barcode('MCR-BC-2', 'gold', 0.916, 4, 10);      // making 40
        $this->barcode('MCR-BC-SOLD', 'gold', 0.916, 7, 100, 1); // sold: not in stock
        $this->barcode('MCR-BC-S', 'silver', 0.925, 100, 0.5); // making 50
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['goldnb'], 'rem_qty' => 3, 'rem_gweight' => 20, 'rem_pweight' => 17.5, 'unitmaking' => 2, 'branch' => $this->branch]); // 40
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['goldnb'], 'rem_qty' => 0, 'rem_gweight' => 0, 'rem_pweight' => 0, 'unitmaking' => 9, 'branch' => $this->branch]);
    }

    /** A bill (or purchase return) with one line. */
    private function document(string $kind, string $date, string $item, float $qty, float $gweight, float $making, float $rate = 1, bool $voided = false): void
    {
        [$header, $lines, $parent] = $kind === 'bill'
            ? ['tbl_bill', 'tbl_bill_details', 'bill_id']
            : ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id'];
        $purity = (float) DB::table('tbl_item')->where('id', $this->item[$item])->value('actual_purity');

        $id = $this->row($header, array_filter([
            'date' => $date, 'party' => $this->party, 'currency' => $rate == 1 ? 1 : 2, 'exchangerate' => $rate, 'branch' => $this->branch,
            'totalmaking' => $making, 'voided_at' => $voided ? '2026-11-20 10:00:00' : null,
        ] + ($kind === 'bill' ? ['billtype' => 1] : ['purchasereturntype' => 1]), fn ($v) => $v !== null));
        $this->row($lines, [
            $parent => $id, 'item_id' => $this->item[$item], 'purity' => $purity, 'quantity' => $qty, 'gweight' => $gweight,
            'pweight' => round($gweight * $purity, 3), 'totalmaking' => $making, 'branch' => $this->branch,
        ]);
    }

    private function purchases(): void
    {
        $this->document('bill', '2026-11-10', 'gold', 2, 20, 200);
        $this->document('bill', '2026-11-12', 'gold', 1, 5, 10, 2);         // another currency: 20 in base
        $this->document('bill', '2026-11-11', 'silver', 1, 100, 80);
        $this->document('bill', '2026-10-15', 'gold', 1, 9, 1000);          // outside the range
        $this->document('bill', '2026-11-13', 'gold', 1, 9, 500, 1, true);  // voided
        $this->document('return', '2026-11-20', 'gold', 1, 5, 30);
    }

    /** @return array<string, array<string, mixed>> metal label => section */
    private function sections(array $report): array
    {
        return array_column($report['sections'], null, 'label');
    }

    // ------------------------------------------------------------------ the service

    public function test_in_stock_making_per_metal_and_purity(): void
    {
        $this->actingAs($this->admin);
        $this->stock();

        $report = app(MakingCostReport::class)->stock($this->branch, null, 'purity');
        $sections = $this->sections($report);

        $this->assertSame(['Gold', 'MCR Silver'], array_keys($sections));
        $gold = array_column($sections['Gold']['rows'], null, 'key');
        $this->assertSame(['0.916', '0.875'], array_keys($gold));
        $this->assertEquals(2, $gold['0.916']['bc_pcs']);
        $this->assertEquals(0, $gold['0.916']['nb_pcs']);
        $this->assertEqualsWithDelta(14, $gold['0.916']['gweight'], 0.001);
        $this->assertEqualsWithDelta(90, $gold['0.916']['making'], 0.001);
        $this->assertEqualsWithDelta(90 / 14, $gold['0.916']['avg'], 0.0001);
        $this->assertEquals(3, $gold['0.875']['nb_pcs']);
        $this->assertEqualsWithDelta(17.5, $gold['0.875']['pweight'], 0.001);
        $this->assertEqualsWithDelta(40, $gold['0.875']['making'], 0.001);
        $this->assertEqualsWithDelta(130, $sections['Gold']['total']['making'], 0.001);
        $this->assertEqualsWithDelta(50, $sections['MCR Silver']['total']['making'], 0.001);
        $this->assertEqualsWithDelta(180, $report['making'], 0.001);

        // Total by Item
        $byItem = $this->sections(app(MakingCostReport::class)->stock($this->branch, null, 'item'));
        $this->assertSame(['MCR-GOLD — MCR gold ring', 'MCR-GOLD-NB — MCR gold scrap'], array_column($byItem['Gold']['rows'], 'label'));

        // one metal
        $silver = app(MakingCostReport::class)->stock($this->branch, $this->silver, 'purity');
        $this->assertSame(['MCR Silver'], array_column($silver['sections'], 'label'));
        $this->assertEqualsWithDelta(50, $silver['making'], 0.001);
    }

    public function test_purchased_making_per_metal_net_of_returns(): void
    {
        $this->actingAs($this->admin);
        $this->purchases();

        $report = app(MakingCostReport::class)->purchased(self::FROM, self::TO, $this->branch, null, 'supplier');
        $sections = $this->sections($report);

        $this->assertSame(['Gold', 'MCR Silver'], array_keys($sections));
        $gold = $sections['Gold']['rows'][0];
        $this->assertSame('MCR Supplier', $gold['label']);
        $this->assertSame((string) $this->party, $gold['key']);
        // 200 + 10 × 2 (exchange rate); the October and the voided bill left out
        $this->assertEqualsWithDelta(220, $gold['purchased'], 0.001);
        $this->assertEqualsWithDelta(30, $gold['returned'], 0.001);
        $this->assertEqualsWithDelta(190, $gold['making'], 0.001);
        $this->assertEquals(2, $gold['pcs']);
        $this->assertEqualsWithDelta(20, $gold['gweight'], 0.001);
        $this->assertEqualsWithDelta(190 / 20, $gold['avg'], 0.0001);
        $this->assertEqualsWithDelta(80, $sections['MCR Silver']['total']['making'], 0.001);
        $this->assertEqualsWithDelta(270, $report['making'], 0.001);

        // Total by Purity / Item
        $byPurity = $this->sections(app(MakingCostReport::class)->purchased(self::FROM, self::TO, $this->branch, null, 'purity'));
        $this->assertSame('0.916', $byPurity['Gold']['rows'][0]['label']);
        $this->assertSame('0.925', $byPurity['MCR Silver']['rows'][0]['label']);
        $byItem = $this->sections(app(MakingCostReport::class)->purchased(self::FROM, self::TO, $this->branch, null, 'item'));
        $this->assertSame('MCR-GOLD — MCR gold ring', $byItem['Gold']['rows'][0]['label']);

        // the metal filter
        $gold = app(MakingCostReport::class)->purchased(self::FROM, self::TO, $this->branch, Metal::GOLD, 'supplier');
        $this->assertSame(['Gold'], array_column($gold['sections'], 'label'));
        $this->assertEqualsWithDelta(190, $gold['making'], 0.001);

        // a wider range takes the October bill in too
        $wide = app(MakingCostReport::class)->purchased('2026-10-01', self::TO, $this->branch, Metal::GOLD, 'supplier');
        $this->assertEqualsWithDelta(1190, $wide['making'], 0.001);
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_page_shows_both_tabs(): void
    {
        $this->stock();
        $this->purchases();
        $amount = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));

        $this->actingAs($this->admin)
            ->get('/makingcostreport')
            ->assertOk()
            ->assertSee('In stock')
            ->assertSee('Purchased')
            ->assertSee('Barcoded pcs')
            ->assertSee('Total Gold')
            ->assertSee('Total MCR Silver')
            ->assertSee('0.875')
            ->assertSee($amount(180))
            ->assertSee('metal=metal-'.$this->silver, false);

        $this->actingAs($this->admin)
            ->get('/makingcostreport?tab=purchased&fromdate=01/11/2026&todate=30/11/2026')
            ->assertOk()
            ->assertSee('Making (returned)')
            ->assertSee('MCR Supplier')
            ->assertSee('purchasereportbypartydetail?id='.$this->party, false)
            ->assertSee($amount(190))
            ->assertSee($amount(270));

        // the silver tab: the gold section is gone
        $this->actingAs($this->admin)
            ->get('/makingcostreport?tab=purchased&fromdate=01/11/2026&todate=30/11/2026&metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Total MCR Silver')
            ->assertDontSee('Total Gold');
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_page_shows_both_tabs(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->stock();
        $this->purchases();
        $amount = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));

        Livewire::actingAs($this->admin)
            ->test(MakingCost::class)
            ->assertOk()
            ->assertSee('Barcoded pcs')
            ->assertSee('Total Gold')
            ->assertSee('Total MCR Silver')
            ->assertSee($amount(180));

        Livewire::withQueryParams(['tab' => 'purchased', 'filters' => ['fromdate' => self::FROM, 'todate' => self::TO]])
            ->actingAs($this->admin)
            ->test(MakingCost::class)
            ->assertOk()
            ->assertSee('Making (returned)')
            ->assertSee('MCR Supplier')
            ->assertSee($amount(190))
            ->assertSee($amount(270));

        $silver = Livewire::withQueryParams(['tab' => 'purchased', 'metal' => 'metal-'.$this->silver, 'filters' => ['fromdate' => self::FROM, 'todate' => self::TO]])
            ->actingAs($this->admin)
            ->test(MakingCost::class)
            ->assertSee('Total MCR Silver')
            ->assertDontSee('Total Gold');

        // Print stays on the tab and the metal; the export holds the rows as shown
        $this->assertStringContainsString('tab=purchased', $silver->instance()->printUrl());
        $this->assertStringContainsString('metal=metal-'.$this->silver, $silver->instance()->printUrl());
        $csv = base64_decode($silver->callAction('exportCsv')->effects['download']['content']);
        $this->assertStringContainsString('Making (returned)', $csv);
        $this->assertStringContainsString('Total MCR Silver', $csv);
        $this->assertStringContainsString('Total making (all metals)', $csv);
    }

    // ------------------------------------------------------------------ permission

    public function test_a_role_without_the_page_cannot_open_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $clerk = $this->admin->replicate();
        $clerk->userid = $this->admin->userid;
        $clerk->role = $this->row('tbl_role', ['allowedurls' => 'stockaging.php']);

        $this->actingAs($clerk)->get('/makingcostreport')->assertRedirect('/');
        $this->assertFalse(MakingCost::canAccess());
        Livewire::actingAs($clerk)->test(MakingCost::class)->assertForbidden();

        $allowed = $this->admin->replicate();
        $allowed->userid = $this->admin->userid;
        $allowed->role = $this->row('tbl_role', ['allowedurls' => 'makingcostreport.php']);

        $this->actingAs($allowed)->get('/makingcostreport')->assertOk()->assertSee('Making Cost');
        $this->assertTrue(MakingCost::canAccess());
    }
}
