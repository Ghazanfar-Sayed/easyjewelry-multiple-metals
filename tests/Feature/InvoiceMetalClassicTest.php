<?php

namespace Tests\Feature;

use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per sales invoice, Classic UI (phase B), as BillMetalClassicTest / BillMetalLayoutTest for purchase
 * bills: the Branch → Metal type wizard (modals/modalchoosebranchmetal) on Create Invoice / 1 / 2 / Wholesale, the
 * "Metal: …" badge (Change on the create pages, read-only on the edit and view pages), the line picker of the
 * invoice's metal on the create and edit pages, the ajax lookups that send the metal (ajax/ajaxedit ?metal=), a
 * non-gold invoice's layout (its metal rate instead of Rate (Ounce) and the Karat Rates switch), the View Invoices
 * Metal column / filter and the "<Metal> Rate @ AED x/pure g" line of the invoice prints.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/InvoiceMetalClassicTest.php
 */
class InvoiceMetalClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private const CREATE = ['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'];

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver (a branch with an invoice counter). */
    private int $mixedBranch;

    /** Trades Gold only. */
    private int $goldBranch;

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

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $branches = DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches with an invoice counter');
        [$this->mixedBranch, $this->goldBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'IMC Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);
        $next = (int) DB::table('tbl_invoice')->max('id') + 1;
        DB::table('tbl_invoice_number')->update(['branch_'.$this->mixedBranch => $next, 'branch_'.$this->goldBranch => $next]);

        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMC-GOLD-'.uniqid(), 'description' => 'IMC gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMC-SILVER-'.uniqid(), 'description' => 'IMC silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMC-GOLDBC-'.uniqid(), 'description' => 'IMC gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'IMC-SILVERBC-'.uniqid(), 'description' => 'IMC silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => 'goldbc', 'silver' => 'silverbc'] as $metal => $item) {
            $this->barcode[$metal] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'IMCB-'.strtoupper($metal).'-'.uniqid(),
                'description' => 'IMC '.$metal.' piece', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 92, 'branch' => $this->mixedBranch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'IMC Customer '.uniqid(), 'type' => 1, 'contact_number' => 'IMC-'.uniqid(), 'currency' => 1, 'branch' => 0, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'IMC Salesman', 'branch' => $this->mixedBranch, 'active' => 1]);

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

    // ------------------------------------------------------------------ the wizard

    public function test_a_create_page_without_a_branch_opens_the_wizard_at_the_branch_step(): void
    {
        foreach (self::CREATE as $page) {
            $response = $this->get('/'.$page)->assertOk()
                ->assertSee('id="choosebranchmetalmodal"', false)
                ->assertSee('data-branch="'.$this->mixedBranch.'"', false)
                ->assertSee('1 Branch')->assertSee('2 Metal type')
                // the old modal is no longer opened by the page itself
                ->assertDontSee("$('#togopagemodalchoosebranch').val(\"".url('/'), false);

            $cfg = $this->wizard($response);
            $this->assertSame(0, $cfg['branch'], $page);
            $this->assertSame([Metal::GOLD, $this->silver], array_column($cfg['metals'][(string) $this->mixedBranch], 'id'), $page);
            $this->assertSame([Metal::GOLD], array_column($cfg['metals'][(string) $this->goldBranch], 'id'), $page);
        }

        $this->assertSame(url('/createinvoice'), $this->wizard($this->get('/createinvoice'))['url']);
        $this->assertSame(url('/createinvoicewholesale'), $this->wizard($this->get('/createinvoicewholesale'))['url']);
        // Create Invoice 1 / 2 go to Create Invoice once the branch is picked, as the legacy pages did; with a branch they stay
        $this->assertSame(url('/createinvoice'), $this->wizard($this->get('/createinvoice1'))['url']);
        $this->assertSame(url('/createinvoice'), $this->wizard($this->get('/createinvoice2'))['url']);
        $this->assertSame(url('/createinvoice2'), $this->wizard($this->get('/createinvoice2?branch='.$this->mixedBranch))['url']);
    }

    public function test_a_branch_of_several_metals_without_a_metal_opens_on_the_metal_step(): void
    {
        foreach (self::CREATE as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&party='.$this->party)->assertOk()
                ->assertViewHas('invoicemetalneeded', true)
                ->assertDontSee('documentmetalbadge', false);

            $cfg = $this->wizard($response);
            $this->assertSame($this->mixedBranch, $cfg['branch'], $page);
            $this->assertTrue($cfg['needed'], $page);
            $this->assertSame(url('/'.$page), $cfg['url'], $page);
        }

        // an unknown metal is no metal
        $this->assertTrue($this->wizard($this->get('/createinvoice?branch='.$this->mixedBranch.'&metal=999999'))['needed']);
    }

    public function test_a_chosen_metal_shows_the_badge_the_hidden_metal_and_only_its_items(): void
    {
        foreach (self::CREATE as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas('invoicemetal', $this->silver)
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertSee('class="documentmetalchange small ml-1"', false)
                ->assertSee('name="invoicemetal" value="'.$this->silver.'"', false);

            $this->assertFalse($this->wizard($response)['needed'], $page);
            [$barcodes, $items] = $this->lineOptions($response);
            $this->assertContains($this->barcode['silver'], $barcodes, $page);
            $this->assertNotContains($this->barcode['gold'], $barcodes, $page);
            $this->assertContains($this->item['silver'], $items, $page);
            $this->assertNotContains($this->item['gold'], $items, $page);

            // the item / barcode lookups send the metal, and an empty answer is refused with a message
            $this->assertStringContainsString('window.ejDocumentMetal = {', $response->getContent());
            $this->assertStringContainsString('id: '.$this->silver.',', $response->getContent());
            $this->assertStringContainsString('data:{id:pid,type:ptype,metal:ejDocumentMetal.id}', $response->getContent());
            $this->assertStringContainsString("if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }", $response->getContent());
        }

        $gold = $this->get('/createinvoice?branch='.$this->mixedBranch.'&metal='.Metal::GOLD)->assertOk();
        [$barcodes, $items] = $this->lineOptions($gold);
        $this->assertContains($this->barcode['gold'], $barcodes);
        $this->assertNotContains($this->barcode['silver'], $barcodes);
        $this->assertContains($this->item['gold'], $items);
        $this->assertNotContains($this->item['silver'], $items);
    }

    public function test_a_branch_of_one_metal_takes_it_without_asking(): void
    {
        $response = $this->get('/createinvoice?branch='.$this->goldBranch)->assertOk()
            ->assertViewHas('invoicemetal', Metal::GOLD)->assertViewHas('invoicemetalneeded', false)
            ->assertSee('Metal: '.Metal::label(Metal::GOLD))
            ->assertDontSee('class="documentmetalchange', false);

        $this->assertFalse($this->wizard($response)['needed']);
        $this->assertCount(1, $this->wizard($response)['metals'][(string) $this->goldBranch]);
    }

    public function test_ajaxedit_answers_nothing_for_a_row_of_another_metal(): void
    {
        $this->get('/ajax/ajaxedit?'.http_build_query(['id' => $this->barcode['gold'], 'type' => 8, 'metal' => $this->silver]))->assertExactJson([]);
        $this->get('/ajax/ajaxedit?'.http_build_query(['id' => $this->item['gold'], 'type' => 7, 'metal' => $this->silver]))->assertExactJson([]);
        $this->get('/ajax/ajaxedit?'.http_build_query(['id' => $this->barcode['silver'], 'type' => 8, 'metal' => $this->silver]))
            ->assertJsonPath('metal_type_id', $this->silver);
        // a Mixed invoice sends metal='': no filter; the refusal asks again without it to name the metal
        $this->get('/ajax/ajaxedit?'.http_build_query(['id' => $this->barcode['gold'], 'type' => 8, 'metal' => '']))
            ->assertJsonPath('metal_type_id', Metal::GOLD);
    }

    // ------------------------------------------------------------------ edit / view pages

    public function test_the_edit_and_view_pages_show_the_metal_read_only_and_its_items(): void
    {
        $silver = $this->invoice([$this->item['silver']], $this->silver);
        $mixed = $this->invoice([$this->item['gold'], $this->item['silver']], null);

        foreach (['editinvoice', 'editinvoice1', 'editinvoice2', 'viewinvoice', 'viewinvoice1'] as $page) {
            $this->get('/'.$page.'?id='.$silver)->assertOk()
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertDontSee('documentmetalchange', false)
                ->assertDontSee('id="choosebranchmetalmodal"', false);
            $this->get('/'.$page.'?id='.$mixed)->assertOk()->assertSee('Metal: Mixed');
        }

        $response = $this->get('/editinvoice?id='.$silver)->assertOk();
        [$barcodes, $items] = $this->lineOptions($response);
        $this->assertContains($this->barcode['silver'], $barcodes);
        $this->assertNotContains($this->barcode['gold'], $barcodes);
        $this->assertStringContainsString('id: '.$this->silver.',', $response->getContent());
        $this->assertStringContainsString('data:{id:pid,type:ptype,metal:ejDocumentMetal.id}', $response->getContent());

        // an old invoice of several metals keeps today's list, and its lookups ask no metal
        $response = $this->get('/editinvoice?id='.$mixed)->assertOk();
        [$barcodes] = $this->lineOptions($response);
        $this->assertContains($this->barcode['silver'], $barcodes);
        $this->assertContains($this->barcode['gold'], $barcodes);
        $this->assertStringContainsString('id: "",', $response->getContent());
    }

    // ------------------------------------------------------------------ layout per metal

    public function test_a_silver_invoice_shows_its_metal_rate_instead_of_the_ounce_rate_and_the_karat_switch(): void
    {
        foreach (self::CREATE as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas('invoicemetalrate', 3.5)
                ->assertSee(Metal::label($this->silver).' rate (AED / pure g)')
                ->assertSee('name="metal_rate" id="invoicemetalrate"', false)
                ->assertSee('value="3.5"', false)
                ->assertSee('data-metal="'.Metal::label($this->silver).'"', false)
                // Rate (Ounce) and the Karat Rates switch: still posted, hidden, no longer required
                ->assertSeeInOrder(['id="invoicemetalrate"', 'style="display:none"', 'Rate (Ounce)', 'name="metalozrate"'], false);
            $this->assertStringNotContainsString('required', $this->inputTag($response, 'metalozrate'), $page);
            $this->assertStringNotContainsString('required', $this->inputTag($response, 'metalgrate'), $page);
        }

        // the Karat Rates switch sits inside the hidden Rate (Ounce) block
        $content = $this->get('/createinvoice?branch='.$this->mixedBranch.'&metal='.$this->silver)->getContent();
        $this->assertSame(1, preg_match('/style="display:none"\s*>\s*<label>Rate \(Ounce\)<\/label>(.*?)
<\/div>/s', $content, $m));
        $this->assertStringContainsString('name="metalozrate"', $m[1]);
        $this->assertStringContainsString('ej-karat-link', $m[1]);

        $id = $this->invoice([$this->item['silver']], $this->silver, ['metal_rate' => 4.25]);
        foreach (['editinvoice', 'editinvoice1', 'editinvoice2'] as $page) {
            $this->get('/'.$page.'?id='.$id)->assertOk()->assertViewHas('invoicemetalrate', 4.25)
                ->assertSee('id="invoicemetalrate"', false)->assertSee('value="4.25"', false)
                ->assertSeeInOrder(['id="invoicemetalrate"', 'style="display:none"', 'Rate (Ounce)'], false);
        }
        foreach (['viewinvoice', 'viewinvoice1'] as $page) {
            $response = $this->get('/'.$page.'?id='.$id)->assertOk()->assertSee('value="4.25"', false);
            $this->assertStringContainsString('readonly', $this->inputTag($response, 'invoicemetalrate'), $page);
        }
    }

    public function test_a_gold_or_mixed_invoice_keeps_the_ounce_rate_and_the_karat_switch(): void
    {
        foreach (['createinvoice', 'createinvoicewholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.Metal::GOLD)->assertOk()
                ->assertViewHas('invoicemetalrate', null)
                ->assertDontSee('id="invoicemetalrate"', false)
                ->assertSee('ej-karat-link', false)
                ->assertSee('name="metalozrate" id="metalozrate"', false)
                ->assertDontSee('style="display:none" >'."\n".'<label>Rate (Ounce)', false);
        }
        $this->assertStringContainsString('required', $this->inputTag($this->get('/createinvoice?branch='.$this->mixedBranch.'&metal='.Metal::GOLD), 'metalozrate'));

        $mixed = $this->invoice([$this->item['gold'], $this->item['silver']], null);
        $response = $this->get('/editinvoice?id='.$mixed)->assertOk()->assertDontSee('id="invoicemetalrate"', false);
        $this->assertStringContainsString('required', $this->inputTag($response, 'metalozrate'));
    }

    // ------------------------------------------------------------------ View Invoices

    public function test_view_invoices_has_a_metal_column_and_filter(): void
    {
        $silver = $this->invoice([$this->item['silver']], $this->silver);
        $gold = $this->invoice([$this->item['gold']], Metal::GOLD);
        $mixed = $this->invoice([$this->item['gold'], $this->item['silver']], null);

        $ids = fn (TestResponse $r) => collect($r->viewData('rows'))->map(fn ($row) => (int) $row['invoice']->id)->all();
        $metalOf = fn (TestResponse $r, int $id) => collect($r->viewData('rows'))->first(fn ($row) => (int) $row['invoice']->id === $id)['metal'];

        $all = $this->get('/viewinvoices')->assertOk()
            ->assertSee('id="invoicemetalfilter"', false)
            ->assertSee('<th>Metal</th>', false)
            ->assertSee('<option value="'.$this->silver.'" >'.Metal::label($this->silver).'</option>', false)
            ->assertSee('<option value="mixed" >Mixed</option>', false)
            ->assertSee('.concat(1 ? [16] : [])', false);
        $this->assertContains($silver, $ids($all));
        $this->assertSame(Metal::label($this->silver), $metalOf($all, $silver));
        $this->assertSame('Mixed', $metalOf($all, $mixed));

        $only = $this->get('/viewinvoices?metal='.$this->silver)->assertOk();
        $this->assertContains($silver, $ids($only));
        $this->assertNotContains($gold, $ids($only));
        $this->assertNotContains($mixed, $ids($only));

        $old = $this->get('/viewinvoices?metal=mixed')->assertOk();
        $this->assertContains($mixed, $ids($old));
        $this->assertNotContains($silver, $ids($old));

        $this->assertContains($gold, $ids($this->get('/viewinvoices?metal=abc')->assertOk()));
    }

    // ------------------------------------------------------------------ prints

    public function test_a_silver_invoice_prints_its_metal_rate_and_a_gold_one_the_gold_rate(): void
    {
        // Unfix + Hedge: priced at the silver rate; its wholesale print shows the silver rate line
        $this->classic([['silver', 1000]], ['invoicemetal' => $this->silver, 'metal_rate' => 4, 'invoicetype' => 1, 'invoicehedgetype' => 1, 'metalozrate' => 0, 'metalgrate' => 0])
            ->assertSessionMissing('swal');
        $silver = $this->newest();
        $this->assertSame($this->silver, (int) DB::table('tbl_invoice')->where('id', $silver)->value('metal_type_id'));

        // (its hedge voucher page prints the silver rate once DocumentHedgeVoucher sets 'ratemetal' for invoices: the Filament side's change)
        $this->get('/invoice?id='.$silver.'&layout=wholesale')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @')->assertSee('AED 4.00/pure g', false);
        // its hedge voucher (page 2) nets the silver to zero and has no "GOLD(g) 0.000" line
        $this->get('/invoice?id='.$silver)->assertOk()
            ->assertSee('Debited '.strtoupper(Metal::label($this->silver)).'(g)')
            ->assertDontSee('GOLD(g)');

        // a gold Fix invoice: unchanged
        $this->classic([['gold', 9000]], ['invoicemetal' => Metal::GOLD])->assertSessionMissing('swal');
        $gold = $this->newest();
        $this->get('/invoice?id='.$gold.'&layout=wholesale')->assertOk()
            ->assertSee('Gold Rate @')->assertSee('/Oz')->assertDontSee('/pure g');
    }

    // ------------------------------------------------------------------ helpers

    /** The page's own <input id="$id"> tag (the first one: the layout's modals come after the page). */
    private function inputTag(TestResponse $response, string $id): string
    {
        $this->assertSame(1, preg_match('/<input[^>]*id="'.$id.'"[^>]*>/', $response->getContent(), $m), $id.' is missing');

        return $m[0];
    }

    /** The wizard's settings (the `var cfg = {...};` of modals/modalchoosebranchmetal). */
    private function wizard(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/var cfg = (\{.*?\});\n/', $response->getContent(), $m), 'the wizard script is missing');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The options of the invoice line picker (the productdetailsid[] select of the page's row template): barcode ids, and
     * the item ids of the "00<id>" (non-barcode) / "0<id>" (item code) options.
     *
     * @return array{0: list<int>, 1: list<int>}
     */
    private function lineOptions(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/name="productdetailsid\[\]"[^>]*><option value="" disabled selected>Select Item<\/option>(.*?)<\/select>/s', $response->getContent(), $m), 'the line picker is missing');
        preg_match_all('/<option\s+value="(0*)(\d+)">/', $m[1], $options, PREG_SET_ORDER);
        $barcodes = $items = [];
        foreach ($options as $option) {
            if ($option[1] === '') {
                $barcodes[] = (int) $option[2];
            } else {
                $items[] = (int) $option[2];
            }
        }

        return [$barcodes, $items];
    }

    /** An invoice of the Gold-and-Silver branch with one line per item. */
    private function invoice(array $items, ?int $metal, array $extra = []): int
    {
        $id = $this->row('tbl_invoice', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'party' => $this->party] + $extra);
        foreach ($items as $item) {
            $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }

    private function newest(): int
    {
        return (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');
    }

    /** A classic create post (InvoiceMetalTest::classic()): a Fix invoice W/O Hedge, tax-free, one line per [item key, subtotal]. */
    private function classic(array $lines, array $extra = []): TestResponse
    {
        $form = [
            'party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'metalozrate' => self::OUNCE,
            'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OUNCE, 3.674), 'metalexchangerate' => 3.674,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'invoicerefnumber' => 'IMC-'.uniqid(), 'roundingamount' => 0, 'credit' => 0,
        ];
        $total = 0.0;
        foreach ($lines as [$item, $subtotal]) {
            $form['item_id'][] = $this->item[$item];
            $form['productdetailsid'][] = 0;
            $form['productbarcodeable'][] = 2;
            $form['productdesc'][] = 'IMC '.$item;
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

        return $this->post('/createinvoice?branch='.$this->mixedBranch, ($extra + $form) + ['savecreateinvoice' => '', 'createinvoicebranch' => $this->mixedBranch, 'exchangeratecreateinvoice' => 1]);
    }
}
