<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Models\Bill;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per purchase bill (App\Support\DocumentMetal, tbl_bill.metal_type_id): the backfill of the
 * existing bills, the resolution of ?metal= / the posted `billmetal`, the refusal of a line of another
 * metal on every save path (classic enter / edit, Filament BillWriter), the metal that an edit never
 * changes, and the old Mixed bill (NULL) that keeps today's rules.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BillMetalTest.php
 */
class BillMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $silver;

    /** Trades Gold only. */
    private int $goldBranch;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** Trades Silver only. */
    private int $silverBranch;

    /** @var array<string, int> gold, silver (non-barcode items) */
    private array $item = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->silver = $this->row('tbl_metal_type', ['name' => 'BM Silver '.uniqid(), 'rate' => 3.5]);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'BM Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'BM Mixed Branch']);
        $this->silverBranch = $this->row('tbl_branch', ['name' => 'BM Silver Branch']);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->silverBranch, 'metal_type_id' => $this->silver],
        ]);

        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'BM-GOLD-'.uniqid(), 'description' => 'BM gold', 'metal_type_id' => Metal::GOLD] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'BM-SILVER-'.uniqid(), 'description' => 'BM silver', 'metal_type_id' => $this->silver] + $line),
        ];

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the backfill

    public function test_the_migration_fills_the_existing_bills_from_their_lines(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('tbl_bill', 'metal_type_id'));

        $gold = $this->oldBill([$this->item['gold'], $this->item['gold']]);
        $silver = $this->oldBill([$this->item['silver']]);
        $empty = $this->oldBill([]);
        $mixed = $this->oldBill([$this->item['gold'], $this->item['silver']]);
        $unknown = $this->oldBill([999999999]); // an item that no longer exists reads as Gold
        $kept = $this->oldBill([$this->item['gold']], metal: $this->silver); // already set: never touched

        $migration = require database_path('migrations/2026_11_30_000000_add_metal_type_id_to_tbl_bill.php');
        $migration->backfill();
        $migration->backfill(); // safe to run again

        $metal = fn (int $id) => DB::table('tbl_bill')->where('id', $id)->value('metal_type_id');
        $this->assertSame(Metal::GOLD, (int) $metal($gold));
        $this->assertSame($this->silver, (int) $metal($silver));
        $this->assertSame(Metal::GOLD, (int) $metal($empty));
        $this->assertNull($metal($mixed));
        $this->assertSame(Metal::GOLD, (int) $metal($unknown));
        $this->assertSame($this->silver, (int) $metal($kept));

        // edited_at (ON UPDATE CURRENT_TIMESTAMP) is left as it was
        $this->assertSame('2026-01-02 03:04:05', DB::table('tbl_bill')->where('id', $gold)->value('edited_at'));
        $this->assertSame('Mixed', DocumentMetal::label($metal($mixed)));
        $this->assertSame(Metal::label($this->silver), DocumentMetal::label($metal($silver)));
    }

    // ------------------------------------------------------------------ resolution

    public function test_the_metal_is_resolved_from_the_request_and_the_branch(): void
    {
        // a branch of several metals: a metal it trades, or nothing yet (to be chosen)
        $this->assertSame($this->silver, DocumentMetal::resolve($this->mixedBranch, (string) $this->silver));
        $this->assertSame(Metal::GOLD, DocumentMetal::resolve($this->mixedBranch, Metal::GOLD));
        $this->assertNull(DocumentMetal::resolve($this->mixedBranch, null));
        $this->assertNull(DocumentMetal::resolve($this->mixedBranch, 'abc'));
        $this->assertNull(DocumentMetal::resolve($this->mixedBranch, 999999));    // no metal: not Gold (unlike Metal::normalise)
        $this->assertTrue(DocumentMetal::needsChoosing($this->mixedBranch, null));
        $this->assertTrue(DocumentMetal::needsChoosing($this->mixedBranch, 999999));
        $this->assertFalse(DocumentMetal::needsChoosing($this->mixedBranch, $this->silver));

        // a branch of one metal takes it, whatever was asked
        $this->assertSame(Metal::GOLD, DocumentMetal::resolve($this->goldBranch, null));
        $this->assertSame(Metal::GOLD, DocumentMetal::resolve($this->goldBranch, $this->silver)); // untraded: ignored
        $this->assertFalse(DocumentMetal::needsChoosing($this->goldBranch, null));
        $this->assertSame($this->silver, DocumentMetal::resolve($this->silverBranch, null));
        $this->assertFalse(DocumentMetal::isValid($this->goldBranch, $this->silver));
        $this->assertSame([$this->silver => Metal::label($this->silver)], DocumentMetal::choices($this->silverBranch));

        // on save: a posted metal the branch does not trade is refused; nothing posted falls back
        $this->assertNotNull(DocumentMetal::forNew($this->goldBranch, $this->silver, [$this->item['gold']])[1]);
        $this->assertSame([Metal::GOLD, null], DocumentMetal::forNew($this->goldBranch, null, [$this->item['gold']]));
        $this->assertSame([$this->silver, null], DocumentMetal::forNew($this->mixedBranch, '', [$this->item['silver']]));
        $this->assertSame([Metal::GOLD, null], DocumentMetal::forNew($this->mixedBranch, null, []));
        [$none, $several] = DocumentMetal::forNew($this->mixedBranch, null, [$this->item['gold'], $this->item['silver']]);
        $this->assertNull($none);
        $this->assertStringContainsString('one metal', $several);

        // the items of another metal, named
        $codes = DocumentMetal::foreignItems(Metal::GOLD, [$this->item['gold'], $this->item['silver']]);
        $this->assertSame([DB::table('tbl_item')->where('id', $this->item['silver'])->value('item_code')], $codes);
        $this->assertSame([], DocumentMetal::foreignItems(null, [$this->item['silver']]));
        $this->assertStringContainsString($codes[0], DocumentMetal::foreignMessage(Metal::GOLD, $codes));

        // an item query limited to one metal
        $ids = DocumentMetal::whereItems(DB::table('tbl_item'), $this->silver)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains($this->item['silver'], $ids);
        $this->assertNotContains($this->item['gold'], $ids);
    }

    public function test_the_pages_receive_the_metal_for_the_wizard(): void
    {
        $this->get('/enterbill?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
            ->assertViewHas('billmetal', $this->silver)->assertViewHas('billmetalneeded', false)
            ->assertSee('name="billmetal" value="'.$this->silver.'"', false);
        $this->get('/enterbillwholesale?branch='.$this->mixedBranch)->assertOk()
            ->assertViewHas('billmetal', null)->assertViewHas('billmetalneeded', true)
            ->assertViewHas('billmetaloptions', DocumentMetal::choices($this->mixedBranch));
        $this->get('/enterbill1?branch='.$this->goldBranch)->assertOk()
            ->assertViewHas('billmetal', Metal::GOLD)->assertViewHas('billmetalneeded', false);

        Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateBill::class)
            ->assertSet('billMetal', $this->silver)->assertSet('billMetalNeeded', false);
        Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateBill::class)
            ->assertSet('billMetal', null)->assertSet('billMetalNeeded', true);
    }

    // ------------------------------------------------------------------ classic saves

    public function test_a_classic_bill_saves_its_metal_and_refuses_another(): void
    {
        $supplier = $this->supplier($this->mixedBranch);
        $count = DB::table('tbl_bill')->count();

        // a Gold bill cannot take a silver line
        $this->post('/enterbill?branch='.$this->mixedBranch, $this->billForm($supplier, $this->mixedBranch, [$this->item['silver']]) + ['billmetal' => Metal::GOLD])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'is for Gold'));
        // lines of several metals and no metal chosen (an old form)
        $this->post('/enterbillwholesale?branch='.$this->mixedBranch, $this->billForm($supplier, $this->mixedBranch, [$this->item['gold'], $this->item['silver']]))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'one metal'));
        // a metal the branch does not trade
        $this->post('/enterbill1?branch='.$this->goldBranch, $this->billForm($supplier, $this->goldBranch, [$this->item['gold']]) + ['billmetal' => $this->silver])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'does not trade the metal chosen'));
        $this->assertSame($count, DB::table('tbl_bill')->count());

        // the chosen metal is stored
        $this->post('/enterbill?branch='.$this->mixedBranch, $this->billForm($supplier, $this->mixedBranch, [$this->item['silver']]) + ['billmetal' => $this->silver])
            ->assertSessionMissing('swal')->assertRedirect();
        $silverBill = (int) DB::table('tbl_bill')->max('id');
        $this->assertSame($this->silver, Bill::findOrFail($silverBill)->metal_type_id);
        $this->assertSame(Metal::label($this->silver), Bill::findOrFail($silverBill)->metalType->name);

        // an old form without `billmetal`: the branch's only metal
        $goldSupplier = $this->supplier($this->goldBranch);
        $this->post('/enterbillwholesale?branch='.$this->goldBranch, $this->billForm($goldSupplier, $this->goldBranch, [$this->item['gold']]))
            ->assertSessionMissing('swal')->assertRedirect();
        $this->assertSame(Metal::GOLD, Bill::findOrFail((int) DB::table('tbl_bill')->max('id'))->metal_type_id);

        // an edit keeps the metal and refuses a line of another one
        $this->post('/editbill?id='.$silverBill, $this->billForm($supplier, $this->mixedBranch, [$this->item['gold']], edit: true))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'cannot take items of another metal'));
        $this->assertSame($this->item['silver'], (int) DB::table('tbl_bill_details')->where('bill_id', $silverBill)->value('item_id'));
        $this->post('/editbillwholesale?id='.$silverBill, $this->billForm($supplier, $this->mixedBranch, [$this->item['silver']], edit: true) + ['billmetal' => Metal::GOLD])
            ->assertSessionMissing('swal')->assertRedirect();
        $this->assertSame($this->silver, Bill::findOrFail($silverBill)->metal_type_id);

        $this->get('/editbill?id='.$silverBill)->assertOk()->assertViewHas('billmetal', $this->silver)->assertViewHas('billmetalneeded', false);
    }

    public function test_an_old_mixed_bill_keeps_working(): void
    {
        $supplier = $this->supplier($this->mixedBranch);
        $this->post('/enterbill?branch='.$this->mixedBranch, $this->billForm($supplier, $this->mixedBranch, [$this->item['gold']]))->assertRedirect();
        $mixed = (int) DB::table('tbl_bill')->max('id');
        DB::table('tbl_bill')->where('id', $mixed)->update(['metal_type_id' => null]); // as the backfill leaves an old bill of several metals

        $this->assertNull(DocumentMetal::editError(null, [$this->item['gold'], $this->item['silver']]));
        $this->get('/editbillwholesale?id='.$mixed)->assertOk()->assertViewHas('billmetal', null)->assertViewHas('billmetallabel', 'Mixed');

        $this->post('/editbill?id='.$mixed, $this->billForm($supplier, $this->mixedBranch, [$this->item['gold'], $this->item['silver']], edit: true))
            ->assertSessionMissing('swal')->assertRedirect();
        $this->assertSame(2, DB::table('tbl_bill_details')->where('bill_id', $mixed)->count());
        $this->assertNull(DB::table('tbl_bill')->where('id', $mixed)->value('metal_type_id'));

        // the Filament writer too
        $data = $this->panelBill($supplier, $this->mixedBranch, [$this->item['gold'], $this->item['silver']]);
        BillWriter::update($mixed, BillWriter::normalize(['id' => $mixed] + $data, BillMath::WHOLESALE, 'edit'), (int) $this->admin->userid);
        $this->assertNull(DB::table('tbl_bill')->where('id', $mixed)->value('metal_type_id'));
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_writer_saves_the_metal_and_refuses_another(): void
    {
        $supplier = $this->supplier($this->mixedBranch);

        try {
            BillWriter::create(['metal_type_id' => Metal::GOLD] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['silver']]), (int) $this->admin->userid);
            $this->fail('a Gold bill takes no silver line');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('is for Gold', $e->errors()['data.details'][0]);
        }

        try {
            BillWriter::create($this->panelBill($supplier, $this->mixedBranch, [$this->item['gold'], $this->item['silver']]), (int) $this->admin->userid);
            $this->fail('a new bill is of one metal');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('one metal', $e->errors()['data.details'][0]);
        }

        $id = BillWriter::create(['metal_type_id' => $this->silver] + $this->panelBill($supplier, $this->mixedBranch, [$this->item['silver']]), (int) $this->admin->userid)['id'];
        $this->assertSame($this->silver, (int) DB::table('tbl_bill')->where('id', $id)->value('metal_type_id'));

        // no metal given: the lines' metal
        $gold = BillWriter::create($this->panelBill($supplier, $this->mixedBranch, [$this->item['gold']]), (int) $this->admin->userid)['id'];
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_bill')->where('id', $gold)->value('metal_type_id'));

        // an edit keeps the metal: another metal's line is refused, a posted metal is ignored
        $edit = fn (array $items, array $extra = []) => BillWriter::update($id, BillWriter::normalize(['id' => $id] + $extra + $this->panelBill($supplier, $this->mixedBranch, $items), BillMath::RETAIL, 'edit'), (int) $this->admin->userid);
        try {
            $edit([$this->item['gold']]);
            $this->fail('an edit keeps the bill\'s metal');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('cannot take items of another metal', $e->errors()['data.details'][0]);
        }
        $edit([$this->item['silver']], ['metal_type_id' => Metal::GOLD]);
        $this->assertSame($this->silver, (int) DB::table('tbl_bill')->where('id', $id)->value('metal_type_id'));

        // the edit page exposes it
        Livewire::test(EditBill::class, ['record' => $id])->assertSet('billMetal', $this->silver);
    }

    // ------------------------------------------------------------------ helpers

    /** A bill as it was before the column: lines only, metal_type_id NULL (or $metal). */
    private function oldBill(array $items, ?int $metal = null): int
    {
        $id = $this->row('tbl_bill', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'edited_at' => '2026-01-02 03:04:05']);
        foreach ($items as $item) {
            $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }

    private function supplier(int $branch): int
    {
        return $this->row('tbl_party', ['party_name' => 'BM Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'BM-'.uniqid(),
            'currency' => 1, 'branch' => $branch, 'country' => 'AE']);
    }

    /** A classic Fix bill post (no hedge, VAT on the subtotal), one line per item of 10 g at 0.92. */
    private function billForm(int $party, int $branch, array $items, bool $edit = false): array
    {
        $n = count($items);
        $gross = 10.0;
        $purity = 0.92;
        $pure = round($gross * $purity, 3);
        $making = 100.0;
        $subtotal = 2500.0;
        $vat = round($subtotal * 0.05, 2);
        $rate = ($subtotal - $making) * InvoiceMath::gramsPerOunceRate() / $pure;

        $form = [
            'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 1, 'billrefnumber' => 'BM-'.uniqid(),
            'metalozrate' => $rate, 'metalgrate' => 500, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'billpurchaser' => (int) $this->admin->userid, 'roundingamount' => 0,
            'totalquantityshow' => $n, 'totalgweightshow' => $gross * $n, 'totalpweightshow' => $pure * $n,
            'subtotalamountshow' => $subtotal * $n, 'vatamountshow' => $vat * $n, 'totalamountshow' => ($subtotal + $vat) * $n,
            'item_id' => $items, 'productdesc' => array_fill(0, $n, 'BM line'), 'productpurity' => array_fill(0, $n, $purity), 'productqty' => array_fill(0, $n, 1),
            'productgweight' => array_fill(0, $n, $gross), 'productpweight' => array_fill(0, $n, $pure), 'productunitmaking' => array_fill(0, $n, $making / $gross),
            'producttotalmaking' => array_fill(0, $n, $making), 'productsubtotal' => array_fill(0, $n, $subtotal), 'productvat' => array_fill(0, $n, $vat),
            'producttotal' => array_fill(0, $n, $subtotal + $vat), 'productbarcodeable' => array_fill(0, $n, 2),
        ];

        return $edit
            ? $form + ['saveeditbill' => 1, 'editbillbranch' => $branch, 'exchangerateeditbill' => 1]
            : $form + ['saveenterbill' => 1, 'enterbillbranch' => $branch, 'exchangerateenterbill' => 1];
    }

    /** Filament form state of an Unfix bill, one non-barcode line per item. */
    private function panelBill(int $party, int $branch, array $items): array
    {
        return BillWriter::normalize([
            'branch' => $branch, 'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2, 'billrefnumber' => 'BMF-'.uniqid(),
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [],
            'details' => array_map(fn (int $item) => [
                'item_id' => $item, 'description' => 'BM line', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 10,
                'taxable' => 1, 'subtotal' => 100, 'totalmaking' => 100, 'barcodeable' => 2, 'pieces' => [],
            ], $items),
        ], BillMath::RETAIL, 'create');
    }
}
