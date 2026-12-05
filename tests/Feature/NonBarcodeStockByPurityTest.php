<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\NonBarcodeStockByPurity;
use App\Models\User;
use App\Services\NonBarcodeStockByPurityService;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * App\Services\NonBarcodeStockByPurityService and its two pages (Classic /nonbarcodestockbypurity,
 * Filament Reports\NonBarcodeStockByPurity).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/NonBarcodeStockByPurityTest.php
 *
 * The fixture items belong to a metal type of their own (created here), so the report filtered on
 * that metal holds exactly the fixture and its totals can be asserted to the gram.
 */
class NonBarcodeStockByPurityTest extends TestCase
{
    protected User $admin;

    protected int $party = 0;

    protected int $metal = 0;

    /** item 0.875 / item 0.750 of the test metal */
    protected int $a = 0;

    protected int $b = 0;

    protected int $invoice = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->admin->branch = 0; // sees every branch
        $this->actingAs($this->admin);

        $this->party = (int) DB::table('tbl_party')->min('id');
        $this->metal = (int) DB::table('tbl_metal_type')->insertGetId(['name' => 'NPTest'.uniqid(), 'rate' => 0]);
        Metal::flush();

        $this->a = $this->item('NPA', 0.875, $this->metal);
        $this->b = $this->item('NPB', 0.75, $this->metal);

        // A: bought 3 pcs / 30 g on 10 Jan in branch 1, 1 pc / 10 g sold on 20 Jan, 1 pc / 5 g sent to branch 2 on 25 Jan
        $this->bill($this->a, '2026-01-10', 3, 30, 26.25, 1);
        $this->invoice = $this->sale($this->a, '2026-01-20', 1, 10, 8.75, 1);
        $this->transfer($this->a, '2026-01-25', 1, 5, 4.375, 1, 2);
        // B: bought 2 pcs / 20 g on 10 Jan in branch 1
        $this->bill($this->b, '2026-01-10', 2, 20, 15, 1);

        // today's balance rows, as the document writers leave them (making 10 / g in branch 1, 20 / g in branch 2)
        $this->balance($this->a, 1, 1, 15, 13.125, 10);
        $this->balance($this->a, 2, 1, 5, 4.375, 20);
        $this->balance($this->b, 1, 2, 20, 15, 8);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    protected function item(string $prefix, float $purity, int $metal): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => '21',
            'item_code' => $prefix.uniqid(),
            'description' => 'Purity report test '.$prefix,
            'standard_purity' => $purity,
            'actual_purity' => $purity,
            'barcodeable' => 2,
            'taxable' => 1,
            'metal_type_id' => $metal,
        ]);
    }

    /** tbl_bill / tbl_invoice ids are not auto-increment (the legacy numbers them itself). */
    protected function insertNumbered(string $table, array $row): int
    {
        $id = (int) DB::table($table)->max('id') + 1;
        DB::table($table)->insert(['id' => $id] + $row);

        return $id;
    }

    protected function bill(int $item, string $date, int $qty, float $g, float $p, int $branch): int
    {
        $bill = $this->insertNumbered('tbl_bill', [
            'billtype' => 2, 'billrefnumber' => 'NP-BILL-'.uniqid(), 'metalozrate' => 2400, 'exchangerate' => 1,
            'date' => $date, 'party' => $this->party, 'currency' => 1, 'branch' => $branch, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_bill_details')->insert([
            'bill_id' => $bill, 'item_id' => $item, 'description' => 'Mix', 'purity' => $p / $g, 'branch' => $branch,
            'quantity' => $qty, 'gweight' => $g, 'pweight' => $p, 'unitmaking' => 10, 'totalmaking' => 10 * $g, 'subtotal' => 100 * $g,
        ]);

        return $bill;
    }

    protected function sale(int $item, string $date, int $qty, float $g, float $p, int $branch): int
    {
        $invoice = $this->insertNumbered('tbl_invoice', [
            'invoicetype' => 2, 'invoicerefnumber' => 'NP-INV-'.uniqid(), 'date' => $date, 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'branch' => $branch, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $invoice, 'item_id' => $item, 'item_details_id' => 0, 'description' => 'Mix',
            'quantity' => $qty, 'gweight' => $g, 'pweight' => $p, 'subtotal' => 120 * $g, 'branch' => $branch,
        ]);

        return $invoice;
    }

    protected function transfer(int $item, string $date, int $qty, float $g, float $p, int $from, int $to): int
    {
        return (int) DB::table('tbl_transfer_metal')->insertGetId([
            'date' => $date, 'type' => 1, 'item_id' => $item, 'item_details_id' => 0, 'from_branch' => $from, 'to_branch' => $to,
            'quantity' => $qty, 'gweight' => $g, 'purity' => $p / $g, 'pweight' => $p, 'creator' => $this->admin->userid,
        ]);
    }

    protected function balance(int $item, int $branch, int $qty, float $g, float $p, float $making): void
    {
        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $item, 'branch' => $branch, 'rem_qty' => $qty, 'rem_gweight' => $g, 'rem_pweight' => $p, 'unitmaking' => $making,
        ]);
    }

    protected function report(?string $asOf = null, ?int $branch = null, ?int $metal = -1, bool $hideZero = true): array
    {
        return app(NonBarcodeStockByPurityService::class)->build($asOf, $branch, $metal === -1 ? $this->metal : $metal, $hideZero);
    }

    /** The line of an item in a report, or null. */
    protected function line(array $report, int $item): ?array
    {
        foreach ($report['metals'] as $metal) {
            foreach ($metal['purities'] as $purity) {
                foreach ($purity['lines'] as $line) {
                    if ($line['item_id'] === $item) {
                        return $line + ['purity' => $purity['purity'], 'metal_id' => $metal['metal_id']];
                    }
                }
            }
        }

        return null;
    }

    protected function assertFigures(array $expected, array $actual): void
    {
        foreach ($expected as $key => $value) {
            $this->assertEqualsWithDelta($value, $actual[$key], 0.0001, $key);
        }
    }

    // ------------------------------------------------------------------ tests

    public function test_both_uis_render_for_the_super_admin(): void
    {
        $this->get('/nonbarcodestockbypurity?metal='.$this->metal)
            ->assertOk()
            ->assertSee('Non-barcode Stock by Purity')
            ->assertSee('Purity 0.875')
            ->assertSee('/viewnonbarcodes?id='.$this->a, false);

        $this->get(NonBarcodeStockByPurity::getUrl().'?'.http_build_query(['filters' => ['metal' => $this->metal]]))
            ->assertOk()
            ->assertSee('Non-barcode Stock by Purity')
            ->assertSee('Purity 0.875')
            ->assertSee('Making/g is today');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(NonBarcodeStockByPurity::class)
            ->set('filters.metal', $this->metal)
            ->assertOk()
            ->assertSee('Purity 0.750')
            ->assertSee('Total '.Metal::label($this->metal));
    }

    public function test_the_export_holds_the_grouped_lines(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $component = Livewire::test(NonBarcodeStockByPurity::class, ['filters' => ['metal' => $this->metal]])
            ->callAction('exportCsv')
            ->assertFileDownloaded();

        $csv = base64_decode($component->effects['download']['content']);
        $this->assertStringContainsString('Purity 0.875', $csv);
        $this->assertStringContainsString('Total '.Metal::label($this->metal).' 0.875', $csv);
        $this->assertStringContainsString('TOTAL', $csv);
        $this->assertStringContainsString('410.00', $csv); // the grand total making value
    }

    public function test_a_purchase_an_invoice_and_a_transfer_give_the_totals_per_purity(): void
    {
        $all = $this->report();
        $this->assertSame([$this->metal], array_column($all['metals'], 'metal_id'));
        $this->assertSame(['0.750', '0.875'], array_column($all['metals'][0]['purities'], 'purity'));

        // A across all branches: 3 − 1 sold; the transfer moves within the company
        $this->assertFigures(['qty' => 2, 'gweight' => 20, 'pweight' => 17.5, 'making_rate' => 12.5, 'making' => 250], $this->line($all, $this->a));
        $this->assertFigures(['qty' => 2, 'gweight' => 20, 'pweight' => 15, 'making_rate' => 8, 'making' => 160], $this->line($all, $this->b));

        // purity subtotals, the metal total and the grand total (one metal: grams too)
        $this->assertFigures(['qty' => 2, 'gweight' => 20, 'pweight' => 15, 'making' => 160], $all['metals'][0]['purities'][0]['totals']);
        $this->assertFigures(['qty' => 2, 'gweight' => 20, 'pweight' => 17.5, 'making' => 250], $all['metals'][0]['purities'][1]['totals']);
        $this->assertFigures(['qty' => 4, 'gweight' => 40, 'pweight' => 32.5, 'making' => 410], $all['metals'][0]['totals']);
        $this->assertFigures(['qty' => 4, 'gweight' => 40, 'pweight' => 32.5, 'making' => 410], $all['totals']);
        $this->assertTrue($all['one_metal']);
        $grand = collect(NonBarcodeStockByPurityService::lines($all))->firstWhere('kind', 'grand_total');
        $this->assertEqualsWithDelta(40, $grand['gweight'], 0.0001);

        // branch 1: bought 3, sold 1, sent 1 away; branch 2 received 1
        $this->assertFigures(['qty' => 1, 'gweight' => 15, 'pweight' => 13.125, 'making_rate' => 10, 'making' => 150], $this->line($this->report(null, 1), $this->a));
        $this->assertFigures(['qty' => 1, 'gweight' => 5, 'pweight' => 4.375, 'making_rate' => 20, 'making' => 100], $this->line($this->report(null, 2), $this->a));
        $this->assertNull($this->line($this->report(null, 2), $this->b)); // zero line hidden
        $this->assertFigures(['qty' => 0, 'gweight' => 0], $this->line($this->report(null, 2, -1, false), $this->b));
    }

    public function test_as_of_today_agrees_with_the_stored_balances_and_the_items_list(): void
    {
        $service = app(NonBarcodeStockByPurityService::class);

        foreach ([null, 1, 2] as $branch) {
            $calculated = $service->balances(date('Y-m-d'), $branch);
            $stored = DB::table('tbl_item_nonbarcode')
                ->when($branch !== null, fn ($q) => $q->where('branch', $branch))
                ->groupBy('item_id')
                ->selectRaw('item_id, SUM(rem_qty) as q, SUM(rem_gweight) as g, SUM(rem_pweight) as p')
                ->get();

            foreach ($stored as $row) {
                $c = $calculated[(int) $row->item_id] ?? (object) ['qty' => 0, 'gweight' => 0, 'pweight' => 0];
                $this->assertEqualsWithDelta((float) $row->q, $c->qty, 0.0001, 'qty of item '.$row->item_id.' branch '.($branch ?? 'all'));
                $this->assertEqualsWithDelta((float) $row->g, $c->gweight, 0.001, 'gweight of item '.$row->item_id.' branch '.($branch ?? 'all'));
                $this->assertEqualsWithDelta((float) $row->p, $c->pweight, 0.001, 'pweight of item '.$row->item_id.' branch '.($branch ?? 'all'));
            }

            // and the Items list helper (fetchavailabilitynonbarcodes) for the fixture
            foreach ([$this->a, $this->b] as $item) {
                [$q, $g, $p] = fetchavailabilitynonbarcodes($item, $branch ?? 'branch');
                $this->assertFigures(['qty' => $q, 'gweight' => $g, 'pweight' => $p], (array) ($calculated[$item] ?? ['qty' => 0, 'gweight' => 0, 'pweight' => 0]));
            }
        }
    }

    public function test_an_as_of_date_before_a_movement_leaves_it_out(): void
    {
        // 15 Jan: the purchase only, sale and transfer come later
        $this->assertFigures(['qty' => 3, 'gweight' => 30, 'pweight' => 26.25, 'making' => 30 * 12.5], $this->line($this->report('2026-01-15'), $this->a));
        // 22 Jan in branch 1: sold, not yet transferred
        $this->assertFigures(['qty' => 2, 'gweight' => 20, 'pweight' => 17.5], $this->line($this->report('2026-01-22', 1), $this->a));
        // 22 Jan in branch 2: nothing yet
        $this->assertNull($this->line($this->report('2026-01-22', 2), $this->a));
        // 9 Jan: nothing bought yet, so the metal shows nothing
        $this->assertSame([], $this->report('2026-01-09')['metals']);

        // the Classic page takes dd/mm/yyyy
        $this->get('/nonbarcodestockbypurity?asof=09/01/2026&metal='.$this->metal)->assertOk()->assertDontSee('Purity 0.875');
    }

    public function test_a_voided_invoice_is_left_out(): void
    {
        DB::table('tbl_invoice')->where('id', $this->invoice)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'test']);

        $this->assertFigures(['qty' => 3, 'gweight' => 30, 'pweight' => 26.25], $this->line($this->report(), $this->a));
        $this->assertFigures(['qty' => 2, 'gweight' => 25], $this->line($this->report(null, 1), $this->a));
    }

    public function test_the_metal_filter(): void
    {
        $gold = $this->item('NPG', 0.916, Metal::GOLD);
        $this->bill($gold, '2026-01-10', 1, 7, 6.412, 1);

        // Gold only: the test metal is not there, the gold item is under 0.916
        $goldReport = $this->report(null, null, Metal::GOLD);
        $this->assertSame([Metal::GOLD], array_column($goldReport['metals'], 'metal_id'));
        $this->assertNull($this->line($goldReport, $this->a));
        $this->assertSame('0.916', $this->line($goldReport, $gold)['purity']);

        // the test metal only
        $mine = $this->report();
        $this->assertNull($this->line($mine, $gold));
        $this->assertNotNull($this->line($mine, $this->a));

        // every metal: both, and the grand total has no grams (different metals)
        $all = $this->report(null, null, null);
        $this->assertNotNull($this->line($all, $gold));
        $this->assertNotNull($this->line($all, $this->a));
        $this->assertFalse($all['one_metal']);
        $grand = collect(NonBarcodeStockByPurityService::lines($all))->firstWhere('kind', 'grand_total');
        $this->assertNull($grand['gweight']);
        $this->assertNull($grand['pweight']);
        $this->assertNotNull($grand['making']);

        // the Classic page filters too
        $this->get('/nonbarcodestockbypurity?metal='.Metal::GOLD)->assertOk()->assertDontSee('Purity report test NPA');
        $this->get('/nonbarcodestockbypurity?metal='.$this->metal)->assertOk()->assertSee('Purity report test NPA');
    }

    public function test_a_role_without_the_permission_cannot_open_it(): void
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'NP test '.uniqid(), 'allowedurls' => 'viewitems.php,stockaging.php']);
        $clerk = $this->admin->replicate();
        $clerk->userid = $this->admin->userid;
        $clerk->role = $role;
        $clerk->branch = 0;
        $this->actingAs($clerk);

        $this->assertFalse(LegacyAccess::allows('nonbarcodestockbypurity'));
        $this->get('/nonbarcodestockbypurity')->assertRedirect('/');
        $this->get(NonBarcodeStockByPurity::getUrl())->assertForbidden();
        $this->get('/stockaging')->assertOk()->assertDontSee(url('/nonbarcodestockbypurity'), false);

        // the page permission the role form offers opens both
        $this->assertArrayHasKey('page.nonbarcodestockbypurity', Permissions::pagePermissions());
        DB::table('tbl_role')->where('id', $role)->update(['allowedurls' => 'viewitems.php,stockaging.php,nonbarcodestockbypurity.php']);
        LegacyAccess::flush();

        $this->get('/nonbarcodestockbypurity')->assertOk();
        $this->get(NonBarcodeStockByPurity::getUrl())->assertOk();
        $this->get('/stockaging')->assertOk()->assertSee(url('/nonbarcodestockbypurity'), false);
    }
}
