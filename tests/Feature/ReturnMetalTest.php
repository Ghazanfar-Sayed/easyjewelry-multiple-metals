<?php

namespace Tests\Feature;

use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\SalesReturns\InvoicedItemPicker;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\SalesReturns\Pages\EditSalesReturn;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\DocumentMetal;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use App\Support\PurchaseReturnMetalRate;
use App\Support\ReturnMetal;
use App\Support\SalesReturnMetalRate;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per sales return / purchase return (App\Support\ReturnMetal, tbl_sales_return / tbl_purchase_return
 * .metal_type_id + .metal_rate), as InvoiceMetalTest / BillMetalTest for invoices and bills: the backfill of the
 * existing returns, the metal and rate stored on every save path (classic enter / edit pages, panel writers and
 * pages), the refusal of a line of another metal and of an original invoice / bill of another metal, the metal an
 * edit never changes, the old Mixed return (NULL) that keeps today's rules, a silver return priced at its metal
 * rate (gold unchanged), and the item sources that take a metal.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ReturnMetalTest.php
 */
class ReturnMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** Trades Silver only. */
    private int $silverBranch;

    /** @var array<string, int> gold, silver (non-barcode items), goldbc, silverbc (barcodeable items) */
    private array $item = [];

    /** @var array<string, int> gold, silver: a barcode in stock in the mixed branch */
    private array $barcode = [];

    private int $party;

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
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $branches = DB::table('tbl_branch')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches');
        [$this->mixedBranch, $this->silverBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'RM Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->silverBranch, 'metal_type_id' => $this->silver],
        ]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1];
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RM-GOLD-'.uniqid(), 'description' => 'RM gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RM-SILVER-'.uniqid(), 'description' => 'RM silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RM-GOLDBC-'.uniqid(), 'description' => 'RM gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RM-SILVERBC-'.uniqid(), 'description' => 'RM silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => 'goldbc', 'silver' => 'silverbc'] as $metal => $item) {
            $this->barcode[$metal] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'RMB-'.strtoupper($metal).'-'.uniqid(),
                'description' => 'RM '.$metal.' piece', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 92, 'branch' => $this->mixedBranch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'RM Party '.uniqid(), 'type' => 1, 'contact_number' => 'RM-'.uniqid(), 'currency' => 1, 'branch' => 0, 'country' => 'AE']);

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    // ------------------------------------------------------------------ the backfill

    public function test_the_migrations_fill_the_existing_returns_from_their_lines(): void
    {
        foreach ([
            ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', '2026_12_02_000000_add_metal_type_id_to_tbl_sales_return.php'],
            ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', '2026_12_02_000200_add_metal_type_id_to_tbl_purchase_return.php'],
        ] as [$table, $details, $fk, $file]) {
            $this->assertTrue(DB::getSchemaBuilder()->hasColumn($table, 'metal_type_id'));
            $this->assertTrue(DB::getSchemaBuilder()->hasColumn($table, 'metal_rate'));

            $old = function (array $items, ?int $metal = null) use ($table, $details, $fk): int {
                $id = $this->row($table, ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'edited_at' => '2026-01-02 03:04:05']);
                foreach ($items as $item) {
                    $this->row($details, [$fk => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
                }

                return $id;
            };
            $gold = $old([$this->item['gold'], $this->item['goldbc']]);
            $silver = $old([$this->item['silver']]);
            $empty = $old([]);
            $mixed = $old([$this->item['gold'], $this->item['silver']]);
            $unknown = $old([999999999]); // an item that no longer exists reads as Gold
            $kept = $old([$this->item['gold']], $this->silver); // already set: never touched

            $migration = require database_path('migrations/'.$file);
            $migration->backfill();
            $migration->backfill(); // safe to run again

            $metal = fn (int $id) => DB::table($table)->where('id', $id)->value('metal_type_id');
            $this->assertSame(Metal::GOLD, (int) $metal($gold), $table);
            $this->assertSame($this->silver, (int) $metal($silver), $table);
            $this->assertSame(Metal::GOLD, (int) $metal($empty), $table);
            $this->assertNull($metal($mixed), $table);
            $this->assertSame(Metal::GOLD, (int) $metal($unknown), $table);
            $this->assertSame($this->silver, (int) $metal($kept), $table);
            $this->assertSame('2026-01-02 03:04:05', DB::table($table)->where('id', $gold)->value('edited_at'), $table.': edited_at kept');
        }
    }

    public function test_the_rate_classes_and_inputs(): void
    {
        $this->assertSame('salesreturnmetal', DocumentMetal::INPUT_SALES_RETURN);
        $this->assertSame('purchasereturnmetal', DocumentMetal::INPUT_PURCHASE_RETURN);
        $this->assertSame(DocumentMetal::INPUT_SALES_RETURN, ReturnMetal::input(ReturnMetal::SALES));
        $this->assertSame('metal_rate', SalesReturnMetalRate::INPUT);
        $this->assertSame(PurchaseReturnMetalRate::class, ReturnMetal::rateClass(ReturnMetal::PURCHASE));

        // a return has no hedge: a non-gold Fix return needs its rate, an Unfix one prices no metal
        $this->assertStringEndsWith('of this Fix sales return.', (string) SalesReturnMetalRate::error($this->silver, '0', 2, null));
        $this->assertStringEndsWith('of this Fix purchase return.', (string) PurchaseReturnMetalRate::error($this->silver, '0', 2, null));
        $this->assertNull(SalesReturnMetalRate::error($this->silver, '0', 1, null));
        $this->assertNull(SalesReturnMetalRate::error(Metal::GOLD, '0', 2, null), 'Gold never reads it');
        $this->assertNull(ReturnMetal::pricing(ReturnMetal::SALES, Metal::GOLD, '4'));
        $this->assertSame(4.0, ReturnMetal::pricing(ReturnMetal::PURCHASE, $this->silver, '4'));
    }

    // ------------------------------------------------------------------ classic sales returns

    public function test_the_classic_pages_receive_the_metal(): void
    {
        foreach (['entersalesreturn' => 'salesreturn', 'entersalesreturn1' => 'salesreturn', 'entersalesreturn2' => 'salesreturn', 'enterpurchasereturn' => 'purchasereturn'] as $page => $kind) {
            $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas($kind.'metal', $this->silver)->assertViewHas($kind.'metalneeded', false)
                ->assertViewHas($kind.'metalrate', 3.5)
                ->assertViewHas($kind.'metaloptions', fn (array $options) => array_keys($options) === [Metal::GOLD, $this->silver]);
            $this->get('/'.$page.'?branch='.$this->mixedBranch)->assertOk()
                ->assertViewHas($kind.'metal', null)->assertViewHas($kind.'metalneeded', true);
            $this->get('/'.$page.'?branch='.$this->silverBranch)->assertOk()
                ->assertViewHas($kind.'metal', $this->silver)->assertViewHas($kind.'metalneeded', false);
        }

        $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $id = $this->newest('tbl_sales_return');
        foreach (['editsalesreturn', 'viewsalesreturn'] as $page) {
            $this->get('/'.$page.'?id='.$id)->assertOk()
                ->assertViewHas('salesreturnmetal', $this->silver)->assertViewHas('salesreturnmetallabel', Metal::label($this->silver))
                ->assertViewHas('salesreturnmetalrate', 4.0);
        }

        $this->purchase($this->mixedBranch, [['silver', 100]], ['purchasereturnmetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $pid = $this->newest('tbl_purchase_return');
        foreach (['editpurchasereturn', 'viewpurchasereturn'] as $page) {
            $this->get('/'.$page.'?id='.$pid)->assertOk()
                ->assertViewHas('purchasereturnmetal', $this->silver)->assertViewHas('purchasereturnmetalrate', 4.0);
        }
        // the edit page offers only the return's metal
        $this->get('/editpurchasereturn?id='.$pid)->assertViewHas('availableitems', fn (string $html) => str_contains($html, '>'.$this->barcodeCode('silver').'<')
            && ! str_contains($html, '>'.$this->barcodeCode('gold').'<'));
    }

    public function test_a_classic_sales_return_saves_its_metal_and_refuses_another(): void
    {
        foreach (['entersalesreturn', 'entersalesreturn1', 'entersalesreturn2'] as $page) {
            $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 4], $page)->assertSessionMissing('swal');
            $row = DB::table('tbl_sales_return')->where('id', $this->newest('tbl_sales_return'))->first();
            $this->assertSame($this->silver, (int) $row->metal_type_id, $page);
            $this->assertEqualsWithDelta(4.0, (float) $row->metal_rate, 0.000001, $page);
        }

        // a line of another metal is refused — nothing saved
        $before = $this->newest('tbl_sales_return');
        $this->sales($this->mixedBranch, [['gold', 1000]], ['salesreturnmetal' => $this->silver])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        // lines of several metals (an old form that posts no metal)
        $this->sales($this->mixedBranch, [['gold', 1000], ['silver', 500]])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'one metal'));
        // a non-gold Fix return needs its rate
        $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 0])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'of this Fix sales return'));
        $this->assertSame($before, $this->newest('tbl_sales_return'));

        // an old form: the lines' metal, no rate on Gold; the branch's only metal
        $this->sales($this->mixedBranch, [['gold', 1000]])->assertSessionMissing('swal');
        $gold = DB::table('tbl_sales_return')->where('id', $this->newest('tbl_sales_return'))->first();
        $this->assertSame(Metal::GOLD, (int) $gold->metal_type_id);
        $this->assertNull($gold->metal_rate);
        $this->sales($this->silverBranch, [['silver', 1000]])->assertSessionMissing('swal');
        $silver = DB::table('tbl_sales_return')->where('id', $this->newest('tbl_sales_return'))->first();
        $this->assertSame($this->silver, (int) $silver->metal_type_id);
        $this->assertEqualsWithDelta(3.5, (float) $silver->metal_rate, 0.000001, 'no rate posted: the Metal Types rate');
    }

    public function test_a_classic_sales_return_edit_keeps_the_metal_and_a_mixed_one_keeps_working(): void
    {
        $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $id = $this->newest('tbl_sales_return');

        $this->sales($this->mixedBranch, [['gold', 1000]], ['salesreturnmetal' => Metal::GOLD], 'editsalesreturn', $id)
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        $this->sales($this->mixedBranch, [['silver', 1200]], ['salesreturnmetal' => Metal::GOLD, 'metal_rate' => 4.5], 'editsalesreturn', $id)->assertSessionMissing('swal');
        $row = DB::table('tbl_sales_return')->where('id', $id)->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(4.5, (float) $row->metal_rate, 0.000001);
        // an edit that posts no rate keeps the stored one
        $this->sales($this->mixedBranch, [['silver', 1200]], [], 'editsalesreturn', $id)->assertSessionMissing('swal');
        $this->assertEqualsWithDelta(4.5, (float) DB::table('tbl_sales_return')->where('id', $id)->value('metal_rate'), 0.000001);

        // an old Mixed return (NULL) takes lines of several metals, as before
        DB::table('tbl_sales_return')->where('id', $id)->update(['metal_type_id' => null, 'metal_rate' => null]);
        $this->sales($this->mixedBranch, [['gold', 1000], ['silver', 500]], [], 'editsalesreturn', $id)->assertSessionMissing('swal');
        $this->assertNull(DB::table('tbl_sales_return')->where('id', $id)->value('metal_type_id'));
        $this->assertSame(2, DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->count());
        $this->get('/editsalesreturn?id='.$id)->assertViewHas('salesreturnmetallabel', 'Mixed')->assertViewHas('salesreturnmetalrate', null);
    }

    public function test_an_original_invoice_or_bill_of_another_metal_is_refused(): void
    {
        // a Gold invoice (its line is a silver item, so that the "sold" check of ReturnNote passes and the metal is what decides)
        $invoice = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->mixedBranch, 'invoicetype' => 2, 'metal_type_id' => Metal::GOLD, 'date' => date('Y-m-d')]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['silver'], 'quantity' => 1, 'branch' => $this->mixedBranch]);
        $before = $this->newest('tbl_sales_return');
        $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 4, 'original_invoice_id' => $invoice])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'its original invoice MSF-'.$invoice.' is for Gold'));
        $this->assertSame($before, $this->newest('tbl_sales_return'));
        try {
            SalesReturnWriter::create($this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4', 'original_invoice_id' => $invoice]));
            $this->fail('the original invoice is of another metal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.original_invoice_id', $e->errors());
        }
        // an invoice of the same metal (or a Mixed one) is fine
        DB::table('tbl_invoice')->where('id', $invoice)->update(['metal_type_id' => null]);
        $this->sales($this->mixedBranch, [['silver', 1000]], ['salesreturnmetal' => $this->silver, 'metal_rate' => 4, 'original_invoice_id' => $invoice])->assertSessionMissing('swal');
        $this->assertSame($invoice, (int) DB::table('tbl_sales_return')->where('id', $this->newest('tbl_sales_return'))->value('original_invoice_id'));

        // a Gold bill
        $bill = $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->mixedBranch, 'billtype' => 2, 'metal_type_id' => Metal::GOLD, 'date' => date('Y-m-d')]);
        $before = $this->newest('tbl_purchase_return');
        $this->purchase($this->mixedBranch, [['silver', 100]], ['purchasereturnmetal' => $this->silver, 'metal_rate' => 4, 'original_bill_id' => $bill])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'its original bill MPF-'.$bill.' is for Gold'));
        $this->assertSame($before, $this->newest('tbl_purchase_return'));
        try {
            PurchaseReturnWriter::create($this->purchaseData($this->mixedBranch, [['silver', 100]], ['metal_type_id' => $this->silver, 'metal_rate' => '4', 'original_bill_id' => $bill]));
            $this->fail('the original bill is of another metal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.original_bill_id', $e->errors());
        }
        $this->purchase($this->mixedBranch, [['gold', 100]], ['purchasereturnmetal' => Metal::GOLD, 'original_bill_id' => $bill])->assertSessionMissing('swal');
    }

    // ------------------------------------------------------------------ classic purchase returns

    public function test_a_classic_purchase_return_saves_its_metal_refuses_another_and_an_edit_keeps_it(): void
    {
        $this->purchase($this->mixedBranch, [['silver', 100]], ['purchasereturnmetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $id = $this->newest('tbl_purchase_return');
        $row = DB::table('tbl_purchase_return')->where('id', $id)->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $row->metal_rate, 0.000001);

        // a barcode line counts with its barcode's item, whatever item id it posts
        $this->purchase($this->mixedBranch, [['silver', 100, $this->barcode['gold']]], ['purchasereturnmetal' => $this->silver, 'metal_rate' => 4])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        $this->assertSame($id, $this->newest('tbl_purchase_return'));
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $this->barcode['gold'])->value('available'), 'the piece is still in stock');

        // the edit: another metal refused, the metal never changes
        $this->purchase($this->mixedBranch, [['gold', 100]], ['purchasereturnmetal' => Metal::GOLD], $id)
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        $this->purchase($this->mixedBranch, [['silver', 120]], ['purchasereturnmetal' => Metal::GOLD, 'metal_rate' => 4.5], $id)->assertSessionMissing('swal');
        $row = DB::table('tbl_purchase_return')->where('id', $id)->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(4.5, (float) $row->metal_rate, 0.000001);

        // an old Mixed return keeps working
        DB::table('tbl_purchase_return')->where('id', $id)->update(['metal_type_id' => null, 'metal_rate' => null]);
        $this->purchase($this->mixedBranch, [['gold', 100], ['silver', 50]], [], $id)->assertSessionMissing('swal');
        $this->assertNull(DB::table('tbl_purchase_return')->where('id', $id)->value('metal_type_id'));
        $this->assertSame(2, DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->count());
    }

    // ------------------------------------------------------------------ panel

    public function test_the_panel_writers_save_the_metal_and_refuse_another(): void
    {
        [$sales] = SalesReturnWriter::create($this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        $this->assertSame($this->silver, $sales->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $sales->metal_rate, 0.000001);
        $purchase = PurchaseReturnWriter::create($this->purchaseData($this->mixedBranch, [['silver', 100]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        $this->assertSame($this->silver, $purchase->metal_type_id);

        // another metal refused on create (a purchase barcode line: its barcode's item) and on edit
        foreach ([
            fn () => SalesReturnWriter::create($this->salesData($this->mixedBranch, [['gold', 1000]], ['metal_type_id' => $this->silver])),
            fn () => PurchaseReturnWriter::create($this->purchaseData($this->mixedBranch, [['silver', 100, $this->barcode['gold']]], ['metal_type_id' => $this->silver])),
            fn () => SalesReturnWriter::update(SalesReturn::findOrFail($sales->id), $this->salesData($this->mixedBranch, [['gold', 1000]], ['metal_type_id' => Metal::GOLD])),
            fn () => PurchaseReturnWriter::update(PurchaseReturn::findOrFail($purchase->id), $this->purchaseData($this->mixedBranch, [['gold', 100]], ['metal_type_id' => Metal::GOLD])),
        ] as $i => $save) {
            try {
                $save();
                $this->fail('case '.$i.': a line of another metal is refused');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('cannot take items of another metal', $e->errors()['data.details'][0], 'case '.$i);
            }
        }
        // a non-gold Fix return needs its rate
        try {
            SalesReturnWriter::create($this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '0']));
            $this->fail('a silver Fix return needs its rate');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.metal_rate', $e->errors());
        }

        // an edit keeps the metal; a Mixed return takes several metals
        SalesReturnWriter::update(SalesReturn::findOrFail($sales->id), $this->salesData($this->mixedBranch, [['silver', 900]], ['metal_type_id' => Metal::GOLD, 'metal_rate' => '4.5']));
        $this->assertSame($this->silver, (int) DB::table('tbl_sales_return')->where('id', $sales->id)->value('metal_type_id'));
        $this->assertEqualsWithDelta(4.5, (float) DB::table('tbl_sales_return')->where('id', $sales->id)->value('metal_rate'), 0.000001);
        DB::table('tbl_sales_return')->where('id', $sales->id)->update(['metal_type_id' => null]);
        SalesReturnWriter::update(SalesReturn::findOrFail($sales->id), $this->salesData($this->mixedBranch, [['gold', 900], ['silver', 100]]));
        $this->assertNull(DB::table('tbl_sales_return')->where('id', $sales->id)->value('metal_type_id'));
        DB::table('tbl_purchase_return')->where('id', $purchase->id)->update(['metal_type_id' => null]);
        PurchaseReturnWriter::update(PurchaseReturn::findOrFail($purchase->id), $this->purchaseData($this->mixedBranch, [['gold', 100], ['silver', 50]]));
        $this->assertSame(2, DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $purchase->id)->count());

        // no metal given: the branch's only metal
        [$only] = SalesReturnWriter::create($this->salesData($this->silverBranch, [['silver', 1000]]));
        $this->assertSame($this->silver, $only->metal_type_id);
    }

    public function test_the_panel_pages_carry_the_metal(): void
    {
        $create = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateSalesReturn::class);
        $this->assertSame($this->silver, $create->get('salesReturnMetal'));
        $this->assertFalse($create->get('salesReturnMetalNeeded'));
        $this->assertSame(3.5, $create->instance()->salesReturnMetalRate());
        $this->assertSame([Metal::GOLD, $this->silver], array_keys($create->instance()->salesReturnMetalOptions()));
        $this->assertTrue(Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateSalesReturn::class)->get('salesReturnMetalNeeded'));
        $createPurchase = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreatePurchaseReturn::class);
        $this->assertSame($this->silver, $createPurchase->get('purchaseReturnMetal'));
        $this->assertSame(3.5, $createPurchase->instance()->purchaseReturnMetalRate());

        [$sales] = SalesReturnWriter::create($this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']));
        $edit = Livewire::test(EditSalesReturn::class, ['record' => $sales->id]);
        $this->assertSame($this->silver, $edit->get('salesReturnMetal'));
        $this->assertSame(Metal::label($this->silver), $edit->instance()->salesReturnMetalLabel());
        $this->assertSame(4.0, $edit->instance()->salesReturnMetalRate());

        $purchase = PurchaseReturnWriter::create($this->purchaseData($this->mixedBranch, [['silver', 100]], ['metal_type_id' => $this->silver]));
        $editPurchase = Livewire::test(EditPurchaseReturn::class, ['record' => $purchase->id]);
        $this->assertSame($this->silver, $editPurchase->get('purchaseReturnMetal'));
        $this->assertSame(3.5, $editPurchase->instance()->purchaseReturnMetalRate(), 'no rate given: the Metal Types rate');
    }

    // ------------------------------------------------------------------ pricing

    public function test_a_silver_return_is_priced_at_its_metal_rate_and_gold_is_unchanged(): void
    {
        // sales (subtotal-driven): 100 g at 0.92 = 92 pure g returned for 1,000 — the making is what is left after the metal at its rate
        $data = $this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(1000 - 92 * 4, ReturnMath::n($data['details']['a']['totalmaking']), 0.005, 'panel maths');
        [$sales] = SalesReturnWriter::create($data);
        $this->assertEqualsWithDelta(1000 - 92 * 4, (float) DB::table('tbl_sales_return_details')->where('salesreturn_id', $sales->id)->sum('totalmaking'), 0.005);
        // the making-driven variant (entersalesreturn2 / lines picked from invoices): subtotal = making + metal at its rate
        $making = SalesReturnWriter::recompute($this->salesData($this->mixedBranch, [['silver', 0]], ['metal_type_id' => $this->silver, 'metal_rate' => '4', 'making_entry' => true], raw: true, totalmaking: 100));
        $this->assertEqualsWithDelta(100 + 92 * 4, ReturnMath::n($making['details']['a']['subtotal']), 0.005);

        // purchase (making-driven): subtotal = making + metal at its rate
        $data = $this->purchaseData($this->mixedBranch, [['silver', 100]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(100 + 92 * 4, ReturnMath::n($data['details']['a']['subtotal']), 0.005);
        $purchase = PurchaseReturnWriter::create($data);
        $this->assertEqualsWithDelta(100 + 92 * 4, (float) DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $purchase->id)->sum('subtotal'), 0.005);

        // a gold return is priced exactly as before (its metal rate is never read)
        $gold = $this->salesData($this->mixedBranch, [['gold', 5000]], ['metal_type_id' => Metal::GOLD, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(5000 - ReturnMath::salesMetalValue(92, self::OUNCE, 1), ReturnMath::n($gold['details']['a']['totalmaking']), 0.005);
        $goldPurchase = $this->purchaseData($this->mixedBranch, [['gold', 100]], ['metal_type_id' => Metal::GOLD, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(100 + ReturnMath::purchaseMetalValue(92, self::OUNCE), ReturnMath::n($goldPurchase['details']['a']['subtotal']), 0.005);
        // no rate given (a form before the field): today's pricing
        $old = $this->salesData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver]);
        $this->assertEqualsWithDelta(1000 - 92 * 3.5, ReturnMath::n($old['details']['a']['totalmaking']), 0.005, 'Metal::rate()');
    }

    // ------------------------------------------------------------------ item sources

    public function test_the_item_sources_take_a_metal(): void
    {
        $silverItem = (string) DB::table('tbl_item')->where('id', $this->item['silver'])->value('item_code');
        $goldItem = (string) DB::table('tbl_item')->where('id', $this->item['gold'])->value('item_code');

        $options = ReturnItemPicker::itemOptions($this->mixedBranch, null, $this->silver);
        $this->assertContains($silverItem, $options);
        $this->assertNotContains($goldItem, $options);
        $this->assertContains($goldItem, ReturnItemPicker::itemOptions($this->mixedBranch), 'no metal: unchanged');

        $found = ReturnItemPicker::searchAvailable('RM', $this->mixedBranch, null, 50, $this->silver);
        $this->assertArrayHasKey(ReturnItemPicker::encodeBarcode($this->barcode['silver']), $found);
        $this->assertArrayNotHasKey(ReturnItemPicker::encodeBarcode($this->barcode['gold']), $found);
        $this->assertArrayHasKey(ReturnItemPicker::encodeNonBarcode($this->item['silver']), $found);
        $this->assertArrayNotHasKey(ReturnItemPicker::encodeNonBarcode($this->item['gold']), $found);
        $this->assertArrayHasKey(ReturnItemPicker::encodeBarcode($this->barcode['gold']), ReturnItemPicker::searchAvailable('RM', $this->mixedBranch));

        $this->assertStringNotContainsString('>'.$goldItem.'<', fetchselectitems($this->mixedBranch, $this->silver));
        $this->assertStringNotContainsString('>'.$this->barcodeCode('gold').'<', getavailableitems($this->mixedBranch, 0, $this->silver));

        // the party's invoiced pieces (entersalesreturn1 / the panel's "Add from invoiced items")
        $invoice = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->mixedBranch, 'date' => date('Y-m-d')]);
        $goldLine = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['goldbc'], 'item_details_id' => $this->barcode['gold'], 'gweight' => 100, 'branch' => $this->mixedBranch]);
        $silverLine = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['silverbc'], 'item_details_id' => $this->barcode['silver'], 'gweight' => 100, 'branch' => $this->mixedBranch]);
        $this->assertSame([$silverLine], array_keys(InvoicedItemPicker::options($this->party, $this->mixedBranch, [], $this->silver)));
        $this->assertEqualsCanonicalizing([$goldLine, $silverLine], array_keys(InvoicedItemPicker::options($this->party, $this->mixedBranch)));
        $lines = InvoicedItemPicker::lines([$goldLine, $silverLine], $this->party, $this->mixedBranch, ['tax' => 2, 'metalozrate' => self::OUNCE, 'exchangerate' => 1, 'metalrate' => 4.0], $this->silver);
        $this->assertCount(1, $lines);
        $this->assertEqualsWithDelta(92 * 4, ReturnMath::n(array_values($lines)[0]['subtotal']), 0.005, 'priced at the return\'s metal rate');

        $this->get('/entersalesreturn1?branch='.$this->mixedBranch.'&party='.$this->party.'&metal='.$this->silver)->assertOk()
            ->assertViewHas('invoiceditems', fn (array $rows) => array_map(fn ($r) => (int) $r['row']->item_id, $rows) === [$this->item['silverbc']]);
    }

    // ------------------------------------------------------------------ helpers

    private function newest(string $table): int
    {
        return (int) DB::table($table)->where('party', $this->party)->max('id');
    }

    private function barcodeCode(string $metal): string
    {
        return (string) DB::table('tbl_item_barcode')->where('id', $this->barcode[$metal])->value('barcode');
    }

    /** The classic lines of [item key, amount, barcode id?] (100 g at 0.92): a sales return's amount is the subtotal, a purchase return's the making. */
    private function lines(array $lines, bool $purchase): array
    {
        $form = [];
        $total = 0.0;
        foreach ($lines as $line) {
            [$item, $amount] = $line;
            $barcode = $line[2] ?? null;
            $subtotal = $purchase ? $amount + 92 * 4 : $amount;
            $form['item_id'][] = $this->item[$item];
            $form['productdetailsid'][] = $barcode ?? 0;
            $form['productbarcodeable'][] = $barcode !== null ? 1 : 2;
            $form['productdesc'][] = 'RM '.$item;
            $form['productpurity'][] = 0.92;
            $form['productqty'][] = 1;
            $form['productgweight'][] = 100;
            $form['productpweight'][] = 92;
            $form['productunitmaking'][] = $purchase ? $amount / 100 : 0;
            $form['producttotalmaking'][] = $purchase ? $amount : 0;
            $form['productsubtotal'][] = $subtotal;
            $form['productvat'][] = 0;
            $form['producttotal'][] = $subtotal;
            $total += $subtotal;
        }

        return $form + [
            'subtotalamountshow' => $total, 'vatamountshow' => 0, 'totalamountshow' => $total, 'roundingamount' => 0,
            'totalquantityshow' => count($lines), 'totalgweightshow' => 100 * count($lines), 'totalpweightshow' => 92 * count($lines),
        ];
    }

    /** A classic sales return post (Fix, tax-free) on $page; with $id an edit. */
    private function sales(int $branch, array $lines, array $extra = [], string $page = 'entersalesreturn', ?int $id = null): TestResponse
    {
        $form = $extra + [
            'party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'salesreturntype' => 2, 'salesreturntax' => 2,
            'salesreturnrefnumber' => 'RM-'.uniqid(), 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
        ] + $this->lines($lines, false);

        if ($id !== null) {
            return $this->post('/'.$page.'?id='.$id, $form + ['saveeditsalesreturn' => '', 'editsalesreturnbranch' => $branch, 'exchangerateeditsalesreturn' => 1]);
        }

        return $this->post('/'.$page.'?branch='.$branch, $form + ['saveentersalesreturn' => '', 'entersalesreturnbranch' => $branch, 'exchangerateentersalesreturn' => 1]);
    }

    /** A classic purchase return post (Fix, tax-free); with $id an edit. */
    private function purchase(int $branch, array $lines, array $extra = [], ?int $id = null): TestResponse
    {
        $form = $extra + [
            'party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'purchasereturntype' => 2, 'purchasereturntax' => 2,
            'purchasereturnrefnumber' => 'RM-'.uniqid(), 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
        ] + $this->lines($lines, true);

        if ($id !== null) {
            return $this->post('/editpurchasereturn?id='.$id, $form + ['saveeditpurchasereturn' => '', 'editpurchasereturnbranch' => $branch, 'exchangerateeditpurchasereturn' => 1]);
        }

        return $this->post('/enterpurchasereturn?branch='.$branch, $form + ['savecreatepurchasereturn' => '', 'createpurchasereturnbranch' => $branch, 'exchangeratecreatepurchasereturn' => 1]);
    }

    /** The panel's sales return form state after SalesReturnWriter::recompute() (Fix, tax-free); lines of [item key, subtotal]. */
    private function salesData(int $branch, array $lines, array $extra = [], bool $raw = false, float $totalmaking = 0): array
    {
        $details = [];
        foreach (array_values($lines) as $i => [$item, $subtotal]) {
            $details[$i === 0 ? 'a' : 'l'.$i] = [
                'item_id' => $this->item[$item], 'description' => 'RM '.$item, 'purity' => 0.92, 'quantity' => 1, 'gweight' => 100,
                'unitmaking' => null, 'totalmaking' => $totalmaking, 'subtotal' => $subtotal, 'taxable' => 1, 'karat' => '', 'barcodeable' => 2, 'pieces' => [],
            ];
        }
        $data = $extra + [
            'branch' => $branch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'salesreturntype' => 2, 'salesreturntax' => 2, 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'roundoff' => 0, 'details' => $details,
        ];

        return $raw ? $data : SalesReturnWriter::recompute($data);
    }

    /** The panel's purchase return form state after PurchaseReturnWriter::recompute() (Fix, tax-free); lines of [item key, making, barcode id?]. */
    private function purchaseData(int $branch, array $lines, array $extra = []): array
    {
        $details = [];
        foreach (array_values($lines) as $i => $line) {
            [$item, $making] = $line;
            $barcode = $line[2] ?? null;
            $details[$i === 0 ? 'a' : 'l'.$i] = [
                'item_details' => $barcode !== null ? ReturnItemPicker::encodeBarcode($barcode) : ReturnItemPicker::encodeNonBarcode($this->item[$item]),
                'item_id' => $this->item[$item], 'description' => 'RM '.$item, 'purity' => 0.92, 'quantity' => 1, 'gweight' => 100,
                'totalmaking' => $making, 'taxable' => 1, 'karat' => '', 'barcodeable' => $barcode !== null ? 1 : 2,
            ];
        }

        return PurchaseReturnWriter::recompute($extra + [
            'branch' => $branch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'purchasereturntype' => 2, 'purchasereturntax' => 2, 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'roundoff' => 0, 'details' => $details,
        ], false);
    }
}
