<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\LegacyOptions;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\BillMetalRate;
use App\Support\ClosingDate;
use App\Support\DocumentMetal;
use App\Support\InvoiceMetalRate;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per sales invoice (App\Support\DocumentMetal, tbl_invoice.metal_type_id) and a non-gold invoice's
 * own metal rate (App\Support\InvoiceMetalRate, tbl_invoice.metal_rate), as BillMetalTest / BillMetalLayoutTest
 * for purchase bills: the backfill of the existing invoices, the metal stored on create (posted `invoicemetal`,
 * the branch's only metal, the lines' metal), the refusal of a line — also a barcode line — of another metal on
 * every save path (classic create / edit, Filament InvoiceSaver), the metal an edit never changes, the old Mixed
 * invoice (NULL) that keeps today's rules, a non-gold invoice priced at its metal rate (lines and hedge fixing),
 * and the item / barcode sources that take a metal.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/InvoiceMetalTest.php
 */
class InvoiceMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver (branch 1: tbl_invoice_number has a counter per branch 1–4 only). */
    private int $mixedBranch;

    /** Trades Silver only. */
    private int $silverBranch;

    /** @var array<string, int> gold, silver (non-barcode items), goldbc, silverbc (barcodeable items) */
    private array $item = [];

    /** @var array<string, int> gold, silver: a barcode in stock in the mixed branch */
    private array $barcode = [];

    private int $party;

    private int $salesman;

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

        $branches = DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches with an invoice counter');
        [$this->mixedBranch, $this->silverBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'IM Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->silverBranch, 'metal_type_id' => $this->silver],
        ]);
        $next = (int) DB::table('tbl_invoice')->max('id') + 1;
        DB::table('tbl_invoice_number')->update(['branch_'.$this->mixedBranch => $next, 'branch_'.$this->silverBranch => $next]);

        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IM-GOLD-'.uniqid(), 'description' => 'IM gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IM-SILVER-'.uniqid(), 'description' => 'IM silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IM-GOLDBC-'.uniqid(), 'description' => 'IM gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IM-SILVERBC-'.uniqid(), 'description' => 'IM silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => 'goldbc', 'silver' => 'silverbc'] as $metal => $item) {
            $this->barcode[$metal] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'IMB-'.strtoupper($metal).'-'.uniqid(),
                'description' => 'IM '.$metal.' piece', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 92, 'branch' => $this->mixedBranch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'IM Customer '.uniqid(), 'type' => 1, 'contact_number' => 'IM-'.uniqid(), 'currency' => 1, 'branch' => 0, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'IM Salesman', 'branch' => $this->mixedBranch, 'active' => 1]);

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

    public function test_the_migration_fills_the_existing_invoices_from_their_lines(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('tbl_invoice', 'metal_type_id'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('tbl_invoice', 'metal_rate'));

        $gold = $this->oldInvoice([$this->item['gold'], $this->item['gold']]);
        $silver = $this->oldInvoice([$this->item['silver']]);
        $empty = $this->oldInvoice([]);
        $mixed = $this->oldInvoice([$this->item['gold'], $this->item['silver']]);
        $unknown = $this->oldInvoice([999999999]); // an item that no longer exists reads as Gold
        $kept = $this->oldInvoice([$this->item['gold']], metal: $this->silver); // already set: never touched

        $migration = require database_path('migrations/2026_11_30_000200_add_metal_type_id_to_tbl_invoice.php');
        $migration->backfill();
        $migration->backfill(); // safe to run again

        $metal = fn (int $id) => DB::table('tbl_invoice')->where('id', $id)->value('metal_type_id');
        $this->assertSame(Metal::GOLD, (int) $metal($gold));
        $this->assertSame($this->silver, (int) $metal($silver));
        $this->assertSame(Metal::GOLD, (int) $metal($empty));
        $this->assertNull($metal($mixed));
        $this->assertSame(Metal::GOLD, (int) $metal($unknown));
        $this->assertSame($this->silver, (int) $metal($kept));

        // edited_at (ON UPDATE CURRENT_TIMESTAMP) is left as it was
        $this->assertSame('2026-01-02 03:04:05', DB::table('tbl_invoice')->where('id', $gold)->value('edited_at'));
        $this->assertSame('Mixed', DocumentMetal::label($metal($mixed)));
    }

    // ------------------------------------------------------------------ the rate helper

    public function test_the_rate_helper_is_shared_by_bills_and_invoices(): void
    {
        $this->assertNull(InvoiceMetalRate::forSave(Metal::GOLD, '4'));
        $this->assertNull(InvoiceMetalRate::forSave(null, '4'), 'Mixed');
        $this->assertSame(4.25, InvoiceMetalRate::forSave($this->silver, '4.25'));
        $this->assertSame(3.5, InvoiceMetalRate::forSave($this->silver, null), 'an old form: the Metal Types rate');
        $this->assertNull(InvoiceMetalRate::pricing($this->silver, null), 'an old form keeps today\'s pricing');
        $this->assertSame(4.25, InvoiceMetalRate::pricing($this->silver, '4.25'));
        $this->assertSame(3.5, InvoiceMetalRate::of((object) ['metal_type_id' => $this->silver, 'metal_rate' => null]));
        $this->assertNull(InvoiceMetalRate::of((object) ['metal_type_id' => Metal::GOLD, 'metal_rate' => 9]));

        $this->assertStringEndsWith('of this Fix invoice.', (string) InvoiceMetalRate::error($this->silver, '0', 2, 2));
        $this->assertStringEndsWith('of this hedged invoice.', (string) InvoiceMetalRate::error($this->silver, '0', 1, 1));
        $this->assertNull(InvoiceMetalRate::error($this->silver, '0', 1, 2), 'an Unfix invoice W/O Hedge prices no metal');
        $this->assertStringEndsWith('of this Fix bill.', (string) BillMetalRate::error($this->silver, '0', 2, 2), 'bills keep their word');
        $this->assertSame('metal_rate', BillMetalRate::INPUT);
        $this->assertSame('invoicemetal', DocumentMetal::INPUT_INVOICE);
    }

    // ------------------------------------------------------------------ classic

    public function test_the_classic_pages_receive_the_metal(): void
    {
        foreach (['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas('invoicemetal', $this->silver)->assertViewHas('invoicemetalneeded', false)
                ->assertViewHas('invoicemetalrate', 3.5)
                ->assertViewHas('invoicemetaloptions', fn (array $options) => array_keys($options) === [Metal::GOLD, $this->silver]);
            $this->get('/'.$page.'?branch='.$this->mixedBranch)->assertOk()
                ->assertViewHas('invoicemetal', null)->assertViewHas('invoicemetalneeded', true);
            $this->get('/'.$page.'?branch='.$this->silverBranch)->assertOk()
                ->assertViewHas('invoicemetal', $this->silver)->assertViewHas('invoicemetalneeded', false);
        }

        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $id = $this->newest();
        foreach (['editinvoice', 'editinvoice1', 'editinvoice2', 'viewinvoice', 'viewinvoice1'] as $page) {
            $this->get('/'.$page.'?id='.$id)->assertOk()
                ->assertViewHas('invoicemetal', $this->silver)->assertViewHas('invoicemetalneeded', false)
                ->assertViewHas('invoicemetallabel', Metal::label($this->silver))->assertViewHas('invoicemetalrate', 4.0);
        }

        // the edit page offers only the invoice's metal (plus its own lines)
        $this->get('/editinvoice?id='.$id)->assertViewHas('availableitems', fn (string $html) => str_contains($html, '>'.$this->barcodeCode('silver').'<')
            && ! str_contains($html, '>'.$this->barcodeCode('gold').'<'));
    }

    public function test_a_classic_invoice_saves_its_metal_and_refuses_another(): void
    {
        // the posted metal
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $invoice = DB::table('tbl_invoice')->where('id', $this->newest())->first();
        $this->assertSame($this->silver, (int) $invoice->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $invoice->metal_rate, 0.000001);

        // a line of another metal is refused — nothing saved
        $before = $this->newest();
        $this->classic($this->mixedBranch, [['gold', 1000]], ['invoicemetal' => $this->silver])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        $this->assertSame($before, $this->newest());

        // also a barcode line: the barcode's item decides, whatever item id the line posts
        $this->classic($this->mixedBranch, [['gold', 1000, $this->barcode['silver']]], ['invoicemetal' => Metal::GOLD])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
        $this->assertSame($before, $this->newest());
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $this->barcode['silver'])->value('available'), 'the piece is still in stock');

        // lines of several metals (an old form that posts no metal)
        $this->classic($this->mixedBranch, [['gold', 1000], ['silver', 500]])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'one metal'));
        $this->assertSame($before, $this->newest());

        // an old form: the lines' metal; a Gold invoice stores no metal rate
        $this->classic($this->mixedBranch, [['gold', 1000]])->assertSessionMissing('swal');
        $gold = DB::table('tbl_invoice')->where('id', $this->newest())->first();
        $this->assertSame(Metal::GOLD, (int) $gold->metal_type_id);
        $this->assertNull($gold->metal_rate);

        // the branch's only metal
        $this->classic($this->silverBranch, [['silver', 1000]])->assertSessionMissing('swal');
        $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('id', $this->newest())->value('metal_type_id'));

        // a gold barcode on a gold invoice is fine, and every create page stores the metal
        $this->classic($this->mixedBranch, [['goldbc', 6000, $this->barcode['gold']]], ['invoicemetal' => Metal::GOLD], 'createinvoicewholesale')->assertSessionMissing('swal');
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_invoice')->where('id', $this->newest())->value('metal_type_id'));
        foreach (['createinvoice1', 'createinvoice2'] as $page) {
            $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4], $page)->assertSessionMissing('swal');
            $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('id', $this->newest())->value('metal_type_id'), $page);
        }
    }

    public function test_a_classic_edit_keeps_the_metal_and_an_old_mixed_invoice_keeps_working(): void
    {
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $id = $this->newest();

        foreach (['editinvoice', 'editinvoice1', 'editinvoice2'] as $page) {
            // another metal is refused, whatever metal the post names
            $this->classic($this->mixedBranch, [['gold', 1000]], ['invoicemetal' => Metal::GOLD], $page, $id)
                ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'cannot take items of another metal'));
            // its own metal saves, at the posted rate; the metal never changes
            $this->classic($this->mixedBranch, [['silver', 1200]], ['invoicemetal' => Metal::GOLD, 'metal_rate' => 4.5], $page, $id)->assertSessionMissing('swal');
            $row = DB::table('tbl_invoice')->where('id', $id)->first();
            $this->assertSame($this->silver, (int) $row->metal_type_id, $page);
            $this->assertEqualsWithDelta(4.5, (float) $row->metal_rate, 0.000001, $page);
        }

        // an old Mixed invoice (NULL) takes lines of several metals, as before
        DB::table('tbl_invoice')->where('id', $id)->update(['metal_type_id' => null, 'metal_rate' => null]);
        $this->classic($this->mixedBranch, [['gold', 1000], ['silver', 500]], [], 'editinvoice', $id)->assertSessionMissing('swal');
        $this->assertNull(DB::table('tbl_invoice')->where('id', $id)->value('metal_type_id'));
        $this->assertSame(2, DB::table('tbl_invoice_details')->where('invoice_id', $id)->count());
        $this->get('/editinvoice?id='.$id)->assertViewHas('invoicemetallabel', 'Mixed')->assertViewHas('invoicemetalrate', null);
    }

    public function test_a_non_gold_invoice_is_priced_at_its_metal_rate(): void
    {
        // 100 g at 0.92 = 92 pure g sold for 1,000: the making is what is left after the metal at the invoice's rate
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4])->assertSessionMissing('swal');
        $this->assertEqualsWithDelta(1000 - 92 * 4, $this->making($this->newest()), 0.005, 'classic: at the posted metal rate');

        // a form that posts no rate (before the field): the metal's Metal Types rate, as the page prices it
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver])->assertSessionMissing('swal');
        $this->assertEqualsWithDelta(1000 - 92 * 3.5, $this->making($this->newest()), 0.005, 'classic: at Metal::rate()');
        $this->assertEqualsWithDelta(3.5, (float) DB::table('tbl_invoice')->where('id', $this->newest())->value('metal_rate'), 0.000001);

        // the rate wins over the hidden gold Rate (Ounce) and the Manual "Karat Rates" switch (gold only)
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4, 'karatrates' => 0, 'metalozrate' => 2500])->assertSessionMissing('swal');
        $this->assertEqualsWithDelta(1000 - 92 * 4, $this->making($this->newest()), 0.005, 'classic: Manual switch and ounce rate ignored');

        // a Fix invoice needs a rate above 0
        $before = $this->newest();
        $this->classic($this->mixedBranch, [['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 0])
            ->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'of this Fix invoice'));
        $this->assertSame($before, $this->newest());

        // the panel's maths and writer: the same figure
        $data = $this->panelData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(1000 - 92 * 4, InvoiceMath::num($data['items']['a']['totalmaking']), 0.005, 'panel maths');
        $id = InvoiceSaver::create($data, InvoiceMath::RETAIL);
        $this->assertEqualsWithDelta(1000 - 92 * 4, $this->making($id), 0.005, 'panel saved');
        $this->assertEqualsWithDelta(4.0, (float) DB::table('tbl_invoice')->where('id', $id)->value('metal_rate'), 0.000001);

        // a gold invoice is priced exactly as before (the metal rate is never read)
        $gold = $this->panelData($this->mixedBranch, [['gold', 5000]], ['metal_type_id' => Metal::GOLD, 'metal_rate' => '4']);
        $this->assertEqualsWithDelta(5000 - InvoiceMath::retailMetalValue(92, self::OUNCE, 1), InvoiceMath::num($gold['items']['a']['totalmaking']), 0.005);
    }

    public function test_a_hedged_silver_invoice_raises_its_fixing_at_the_metal_rate(): void
    {
        // Unfix + Hedge: no gold Rate (Ounce) at all, the fixing is priced at the invoice's silver rate
        $this->classic($this->mixedBranch, [['silver', 1000]], [
            'invoicemetal' => $this->silver, 'metal_rate' => 4, 'invoicetype' => 1, 'invoicehedgetype' => 1, 'metalozrate' => 0, 'metalgrate' => 0,
        ])->assertSessionMissing('swal');
        $id = $this->newest();
        $fixing = DB::table('tbl_fix_metal')->where('invoice_id', $id)->get();
        $this->assertCount(1, $fixing);
        $this->assertSame($this->silver, (int) $fixing[0]->metal_type_id);
        $this->assertEqualsWithDelta(4.0, (float) $fixing[0]->metalgrate, 0.0001, 'the fixing at the metal rate, not Metal::rate()');
        $this->assertEqualsWithDelta(92.0, (float) $fixing[0]->pweight, 0.001);
        $this->assertEqualsWithDelta(1000 - 92 * 4, $this->making($id), 0.005);

        // the same through the panel's writer
        $data = $this->panelData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '4.2', 'invoicetype' => 1, 'invoicehedgetype' => 1, 'metalozrate' => 0]);
        $panel = InvoiceSaver::create($data, InvoiceMath::RETAIL);
        $this->assertEqualsWithDelta(4.2, (float) DB::table('tbl_fix_metal')->where('invoice_id', $panel)->value('metalgrate'), 0.0001);

        // a hedged silver invoice with no rate is refused (classic and panel)
        $before = $this->newest();
        $this->classic($this->mixedBranch, [['silver', 1000]], [
            'invoicemetal' => $this->silver, 'metal_rate' => 0, 'invoicetype' => 1, 'invoicehedgetype' => 1, 'metalozrate' => 0, 'metalgrate' => 0,
        ])->assertSessionHas('swal', fn ($swal) => str_contains(json_encode($swal), 'of this hedged invoice'));
        $this->assertSame($before, $this->newest());
        try {
            InvoiceSaver::create($this->panelData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver, 'metal_rate' => '0', 'invoicetype' => 1, 'invoicehedgetype' => 1, 'metalozrate' => 0]), InvoiceMath::RETAIL);
            $this->fail('a hedged silver invoice needs its rate');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.metal_rate', $e->errors());
        }
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_pages_and_writer_save_the_metal_and_refuse_another(): void
    {
        // the writer: another metal (also a barcode of another metal) refused on create and on edit
        foreach ([[['gold', 1000]], [['goldbc', 6000, $this->barcode['silver']]]] as $lines) {
            try {
                InvoiceSaver::create($this->panelData($this->mixedBranch, $lines, ['metal_type_id' => $this->silver]), InvoiceMath::RETAIL);
                $this->fail('a line of another metal is refused');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('cannot take items of another metal', $e->errors()['data.items'][0]);
            }
        }
        $id = InvoiceSaver::create($this->panelData($this->mixedBranch, [['silver', 1000]], ['metal_type_id' => $this->silver]), InvoiceMath::RETAIL);
        $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('id', $id)->value('metal_type_id'));
        try {
            InvoiceSaver::update(Invoice::findOrFail($id), $this->panelData($this->mixedBranch, [['gold', 1000]], ['metal_type_id' => Metal::GOLD]));
            $this->fail('an edit keeps the metal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.items', $e->errors());
        }

        // the pages: ?metal= on create; the stored metal on edit
        $create = Livewire::withQueryParams(['branch' => $this->mixedBranch, 'metal' => $this->silver])->test(CreateInvoice::class);
        $this->assertSame($this->silver, $create->get('invoiceMetal'));
        $this->assertFalse($create->get('invoiceMetalNeeded'));
        $this->assertSame(3.5, $create->instance()->invoiceMetalRate());
        $this->assertSame([Metal::GOLD, $this->silver], array_keys($create->instance()->invoiceMetalOptions()));
        $this->assertTrue(Livewire::withQueryParams(['branch' => $this->mixedBranch])->test(CreateInvoice::class)->get('invoiceMetalNeeded'));

        $edit = Livewire::test(EditInvoice::class, ['record' => $id]);
        $this->assertSame($this->silver, $edit->get('invoiceMetal'));
        $this->assertSame(Metal::label($this->silver), $edit->instance()->invoiceMetalLabel());
        $this->assertSame(3.5, $edit->instance()->invoiceMetalRate(), 'no rate posted by the panel yet: the Metal Types rate');

        // a silver-only branch: the panel create stores Silver
        $party = $this->row('tbl_party', ['party_name' => 'IM Silver Customer '.uniqid(), 'type' => 1, 'contact_number' => 'IMS-'.uniqid(), 'currency' => 1, 'branch' => $this->silverBranch, 'country' => 'AE']);
        Livewire::test(CreateInvoice::class)
            ->set('data.branch', $this->silverBranch)->set('data.party', $party)->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', 2)->set('data.invoicehedgetype', 2)->set('data.invoicetax', 2)->set('data.metalozrate', self::OUNCE)
            ->set('data.items', ['a' => $this->panelLine('silver', 1000)])->set('data.payments', [])
            ->call('create')->assertHasNoErrors();
        $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('party', $party)->value('metal_type_id'));
    }

    // ------------------------------------------------------------------ the item / barcode sources

    public function test_the_item_and_barcode_sources_take_a_metal(): void
    {
        $gold = $this->barcodeCode('gold');
        $silver = $this->barcodeCode('silver');
        $silverItem = (string) DB::table('tbl_item')->where('id', $this->item['silver'])->value('item_code');
        $goldItem = (string) DB::table('tbl_item')->where('id', $this->item['gold'])->value('item_code');

        $html = getavailableitems($this->mixedBranch, 0, $this->silver);
        $this->assertStringContainsString('>'.$silver.'<', $html);
        $this->assertStringNotContainsString('>'.$gold.'<', $html);
        $this->assertStringContainsString('*'.$silverItem.'*', $html);
        $this->assertStringNotContainsString('*'.$goldItem.'*', $html);
        $this->assertStringContainsString('>'.$gold.'<', getavailableitems($this->mixedBranch), 'no metal: unchanged');

        $this->assertContains($silver, LegacyOptions::availableBarcodes($this->mixedBranch, $this->silver));
        $this->assertNotContains($gold, LegacyOptions::availableBarcodes($this->mixedBranch, $this->silver));
        $this->assertContains($gold, LegacyOptions::searchAvailableBarcodes($this->mixedBranch, 'IMB-', Metal::GOLD));
        $this->assertNotContains($silver, LegacyOptions::searchAvailableBarcodes($this->mixedBranch, 'IMB-', Metal::GOLD));
        $this->assertArrayHasKey('00'.$this->item['silver'], LegacyOptions::nonBarcodeItems('00', $this->mixedBranch, $this->silver));
        $this->assertArrayNotHasKey('00'.$this->item['gold'], LegacyOptions::nonBarcodeItems('00', $this->mixedBranch, $this->silver));

        $found = ItemPicker::search('IM-', $this->mixedBranch, metal: $this->silver) + ItemPicker::search('IMB-', $this->mixedBranch, metal: $this->silver);
        $this->assertArrayHasKey(ItemPicker::encode(ItemPicker::BARCODE, $this->barcode['silver']), $found);
        $this->assertArrayNotHasKey(ItemPicker::encode(ItemPicker::BARCODE, $this->barcode['gold']), $found);
        $this->assertArrayHasKey(ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['silver']), $found);
        $this->assertArrayNotHasKey(ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['gold']), $found);
        $this->assertArrayHasKey(ItemPicker::encode(ItemPicker::BARCODE, $this->barcode['gold']), ItemPicker::search('IMB-', $this->mixedBranch), 'no metal: unchanged');

        // the ajax row lookup the classic line pickers use: a row of another metal is not found when a metal is asked
        $this->postJson('/ajax/ajaxedit', ['id' => $this->barcode['gold'], 'type' => 8])->assertJsonPath('barcode', $gold);
        $this->postJson('/ajax/ajaxedit', ['id' => $this->barcode['gold'], 'type' => 8, 'metal' => $this->silver])->assertExactJson([]);
        $this->postJson('/ajax/ajaxedit', ['id' => $this->barcode['silver'], 'type' => 8, 'metal' => $this->silver])->assertJsonPath('barcode', $silver);
        $this->postJson('/ajax/ajaxedit', ['id' => $this->item['gold'], 'type' => 7, 'metal' => $this->silver])->assertExactJson([]);
    }

    // ------------------------------------------------------------------ helpers

    private function oldInvoice(array $items, ?int $metal = null): int
    {
        $id = $this->row('tbl_invoice', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'edited_at' => '2026-01-02 03:04:05']);
        foreach ($items as $item) {
            $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }

    private function newest(): int
    {
        return (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');
    }

    private function making(int $id): float
    {
        return (float) DB::table('tbl_invoice_details')->where('invoice_id', $id)->sum('totalmaking');
    }

    private function barcodeCode(string $metal): string
    {
        return (string) DB::table('tbl_item_barcode')->where('id', $this->barcode[$metal])->value('barcode');
    }

    /**
     * A classic create (or, with $id, edit) post: a Fix invoice W/O Hedge, tax-free, one line per [item key, subtotal,
     * barcode id?] of 100 g at 0.92 (92 pure g). $extra overrides the header.
     */
    private function classic(int $branch, array $lines, array $extra = [], string $page = 'createinvoice', ?int $id = null): TestResponse
    {
        $edit = $id !== null;
        $form = [
            'party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'metalozrate' => self::OUNCE,
            'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OUNCE, 3.674), 'metalexchangerate' => 3.674,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'invoicerefnumber' => 'IM-'.uniqid(), 'roundingamount' => 0, 'credit' => 0,
        ];
        $total = 0.0;
        foreach ($lines as $line) {
            [$item, $subtotal] = $line;
            $barcode = $line[2] ?? null;
            $form['item_id'][] = $this->item[$item];
            $form['productdetailsid'][] = $barcode ?? 0;
            $form['productbarcodeable'][] = $barcode !== null ? 1 : 2;
            $form['productdesc'][] = 'IM '.$item;
            $form['productpurity'][] = 0.92;
            $form['productqty'][] = 1;
            $form['productgweight'][] = 100;
            $form['productpweight'][] = 92;
            $form['productunitmaking'][] = 0;
            $form['producttotalmaking'][] = 0;
            $form['productsubtotal'][] = $subtotal;
            $form['productvat'][] = 0;
            $form['producttotal'][] = $subtotal;
            $total += $subtotal;
        }
        $form += [
            'subtotalamountshow' => $total, 'vatamountshow' => 0, 'totalamountshow' => $total,
            'totalquantityshow' => count($lines), 'totalgweightshow' => 100 * count($lines), 'totalpweightshow' => 92 * count($lines),
        ];
        $form = $extra + $form;

        if ($edit) {
            return $this->post('/'.$page.'?id='.$id, $form + ['saveeditinvoice' => '', 'editinvoicebranch' => $branch, 'exchangerateeditinvoice' => 1]);
        }

        return $this->post('/'.$page.'?branch='.$branch, $form + ['savecreateinvoice' => '', 'createinvoicebranch' => $branch, 'exchangeratecreateinvoice' => 1]);
    }

    /** One Filament line of [item key, subtotal, barcode id?] (100 g at 0.92). */
    private function panelLine(string $item, float $subtotal, ?int $barcode = null): array
    {
        return [
            'pid' => $barcode !== null ? ItemPicker::encode(ItemPicker::BARCODE, $barcode) : ItemPicker::encode(ItemPicker::NONBARCODE, $this->item[$item]),
            'item_id' => $this->item[$item], 'item_details_id' => $barcode ?? $this->item[$item], 'barcodeable' => $barcode !== null ? 1 : 2,
            'taxable' => 1, 'karat' => '', 'description' => 'IM '.$item, 'purity' => '0.920', 'quantity' => 1, 'gweight' => '100.000', 'pweight' => '92.000',
            'unitmaking' => '0.00', 'totalmaking' => '0.00', 'subtotal' => number_format($subtotal, 2, '.', ''), 'vat' => '0.00', 'total' => number_format($subtotal, 2, '.', ''),
        ];
    }

    /** The panel's form state for InvoiceSaver after InvoiceMath::recompute() (Fix, W/O Hedge, tax-free unless $extra says). */
    private function panelData(int $branch, array $lines, array $extra = []): array
    {
        $items = [];
        foreach (array_values($lines) as $i => $line) {
            $items[$i === 0 ? 'a' : 'l'.$i] = $this->panelLine($line[0], (float) $line[1], $line[2] ?? null);
        }

        return InvoiceMath::recompute($extra + [
            'branch' => $branch, 'party' => $this->party, 'date' => date('Y-m-d'), 'salesman' => $this->salesman, 'currency' => 1, 'exchangerate' => 1,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicerefnumber' => 'IM-P-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalexchangerate' => 3.674, 'karatrates' => true, 'roundingamount' => 0, 'credit' => 0,
            'payments' => [], 'items' => $items,
        ], InvoiceMath::RETAIL);
    }
}
