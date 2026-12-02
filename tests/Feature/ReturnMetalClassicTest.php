<?php

namespace Tests\Feature;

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
 * One metal per sales return / purchase return, Classic UI (phase B), as InvoiceMetalClassicTest for sales
 * invoices: the Branch → Metal type wizard (modals/modalchoosebranchmetal) on Enter Sales Return / 1 / 2 and
 * Enter Purchase Return, the hidden `salesreturnmetal` / `purchasereturnmetal` and the "Metal: …" badge (Change on
 * the create pages, read-only on the edit and view pages), the line picker of the return's metal and the ajax
 * lookups that send it, a non-gold return's layout (its metal rate instead of Rate (Ounce) — the lines are priced
 * at it by the page JS, which a feature test cannot run, so the markup is asserted), the View Sales Returns / View
 * Purchase Returns Metal column and filter, and the "<Metal> Rate @ AED x/pure g" line of the Classic purchase
 * return print (/billremovedpart?type=2).
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ReturnMetalClassicTest.php
 */
class ReturnMetalClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    /** page => [view-variable prefix, the line picker's input name] */
    private const CREATE = [
        'entersalesreturn' => ['salesreturn', 'item_id'],
        'entersalesreturn1' => ['salesreturn', 'item_id'],
        'entersalesreturn2' => ['salesreturn', 'item_id'],
        'enterpurchasereturn' => ['purchasereturn', 'productdetailsid'],
    ];

    private User $admin;

    private int $silver;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** Trades Gold only. */
    private int $goldBranch;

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

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $branches = DB::table('tbl_branch')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $branches, 'two branches');
        [$this->mixedBranch, $this->goldBranch] = $branches;

        $this->silver = $this->row('tbl_metal_type', ['name' => 'RMC Silver '.uniqid(), 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->whereIn('branch_id', $branches)->delete();
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1];
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMC-GOLD-'.uniqid(), 'description' => 'RMC gold', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2] + $line),
            'silver' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMC-SILVER-'.uniqid(), 'description' => 'RMC silver', 'metal_type_id' => $this->silver, 'barcodeable' => 2] + $line),
            'goldbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMC-GOLDBC-'.uniqid(), 'description' => 'RMC gold piece', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 1] + $line),
            'silverbc' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'RMC-SILVERBC-'.uniqid(), 'description' => 'RMC silver piece', 'metal_type_id' => $this->silver, 'barcodeable' => 1] + $line),
        ];
        foreach (['gold' => 'goldbc', 'silver' => 'silverbc'] as $metal => $item) {
            $this->barcode[$metal] = $this->row('tbl_item_barcode', ['item_id' => $this->item[$item], 'barcode' => 'RMCB-'.strtoupper($metal).'-'.uniqid(),
                'description' => 'RMC '.$metal.' piece', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 92, 'branch' => $this->mixedBranch,
                'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        }

        $this->party = $this->row('tbl_party', ['party_name' => 'RMC Party '.uniqid(), 'type' => 1, 'contact_number' => 'RMC-'.uniqid(), 'currency' => 1, 'branch' => 0, 'country' => 'AE']);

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
        foreach (array_keys(self::CREATE) as $page) {
            $response = $this->get('/'.$page.'?party='.$this->party)->assertOk()
                ->assertSee('id="choosebranchmetalmodal"', false)
                ->assertSee('1 Branch')->assertSee('2 Metal type')
                // the old modal is no longer opened by the page itself
                ->assertDontSee("$('#togopagemodalchoosebranch').val(\"".url('/'), false);

            $cfg = $this->wizard($response);
            $this->assertSame(0, $cfg['branch'], $page);
            $this->assertSame([Metal::GOLD, $this->silver], array_column($cfg['metals'][(string) $this->mixedBranch], 'id'), $page);
            $this->assertSame([Metal::GOLD], array_column($cfg['metals'][(string) $this->goldBranch], 'id'), $page);
        }

        $this->assertSame(url('/entersalesreturn'), $this->wizard($this->get('/entersalesreturn'))['url']);
        $this->assertSame(url('/entersalesreturn1'), $this->wizard($this->get('/entersalesreturn1?party='.$this->party))['url']);
        $this->assertSame(url('/enterpurchasereturn'), $this->wizard($this->get('/enterpurchasereturn'))['url']);
        // Enter Sales Return 2 goes to Enter Sales Return once the branch is picked, as the legacy page did; with a branch it stays
        $this->assertSame(url('/entersalesreturn'), $this->wizard($this->get('/entersalesreturn2'))['url']);
        $this->assertSame(url('/entersalesreturn2'), $this->wizard($this->get('/entersalesreturn2?branch='.$this->mixedBranch))['url']);
    }

    public function test_a_branch_of_several_metals_without_a_metal_opens_on_the_metal_step(): void
    {
        foreach (self::CREATE as $page => [$kind]) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&party='.$this->party)->assertOk()
                ->assertViewHas($kind.'metalneeded', true)
                ->assertDontSee('documentmetalbadge', false);

            $cfg = $this->wizard($response);
            $this->assertSame($this->mixedBranch, $cfg['branch'], $page);
            $this->assertTrue($cfg['needed'], $page);
            $this->assertSame(url('/'.$page), $cfg['url'], $page);
        }

        // an unknown metal is no metal
        $this->assertTrue($this->wizard($this->get('/entersalesreturn?branch='.$this->mixedBranch.'&metal=999999'))['needed']);
    }

    public function test_a_chosen_metal_shows_the_badge_the_hidden_metal_and_only_its_items(): void
    {
        foreach (self::CREATE as $page => [$kind, $picker]) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver.'&party='.$this->party)->assertOk()
                ->assertViewHas($kind.'metal', $this->silver)
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertSee('class="documentmetalchange small ml-1"', false)
                ->assertSee('name="'.$kind.'metal" value="'.$this->silver.'"', false);

            $this->assertFalse($this->wizard($response)['needed'], $page);
            [$barcodes, $items] = $this->lineOptions($response, $picker);
            $this->assertContains($this->item['silver'], $items, $page);
            $this->assertNotContains($this->item['gold'], $items, $page);
            if ($picker === 'productdetailsid') {
                // a purchase return also lists the stock barcodes: only the silver ones
                $this->assertContains($this->barcode['silver'], $barcodes, $page);
                $this->assertNotContains($this->barcode['gold'], $barcodes, $page);
            } else {
                $this->assertContains($this->item['silverbc'], $items, $page);
                $this->assertNotContains($this->item['goldbc'], $items, $page);
            }

            // the item / barcode lookups send the metal, and an empty answer is refused with a message
            $content = $response->getContent();
            $this->assertStringContainsString('window.ejDocumentMetal = {', $content, $page);
            $this->assertStringContainsString('id: '.$this->silver.',', $content, $page);
            $this->assertStringContainsString('data:{id:pid,type:ptype,metal:ejDocumentMetal.id}', $content, $page);
            $this->assertStringContainsString("if (ejDocumentMetal.missing(data)) { ejDocumentMetal.refused(pid, ptype, $('.pid'+rowcount)); return; }", $content, $page);
        }

        $gold = $this->get('/entersalesreturn?branch='.$this->mixedBranch.'&metal='.Metal::GOLD)->assertOk();
        [, $items] = $this->lineOptions($gold, 'item_id');
        $this->assertContains($this->item['gold'], $items);
        $this->assertNotContains($this->item['silver'], $items);

        $gold = $this->get('/enterpurchasereturn?branch='.$this->mixedBranch.'&metal='.Metal::GOLD)->assertOk();
        [$barcodes] = $this->lineOptions($gold, 'productdetailsid');
        $this->assertContains($this->barcode['gold'], $barcodes);
        $this->assertNotContains($this->barcode['silver'], $barcodes);
    }

    public function test_a_branch_of_one_metal_takes_it_without_asking(): void
    {
        foreach (self::CREATE as $page => [$kind]) {
            $response = $this->get('/'.$page.'?branch='.$this->goldBranch.'&party='.$this->party)->assertOk()
                ->assertViewHas($kind.'metal', Metal::GOLD)->assertViewHas($kind.'metalneeded', false)
                ->assertSee('Metal: '.Metal::label(Metal::GOLD))
                ->assertSee('name="'.$kind.'metal" value="'.Metal::GOLD.'"', false)
                ->assertDontSee('class="documentmetalchange', false);

            $this->assertFalse($this->wizard($response)['needed'], $page);
        }
    }

    public function test_enter_sales_return_1_offers_only_the_invoiced_items_of_the_return_metal(): void
    {
        $invoice = $this->row('tbl_invoice', ['branch' => $this->mixedBranch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1]);
        $gold = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['goldbc'], 'item_details_id' => $this->barcode['gold'], 'branch' => $this->mixedBranch, 'gweight' => 100, 'pweight' => 92, 'total' => 9000]);
        $silver = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $this->item['silverbc'], 'item_details_id' => $this->barcode['silver'], 'branch' => $this->mixedBranch, 'gweight' => 100, 'pweight' => 92, 'total' => 400]);

        $items = fn (TestResponse $r) => collect($r->viewData('invoiceditems'))->map(fn ($entry) => (int) $entry['row']->item_id)->all();

        $base = '/entersalesreturn1?party='.$this->party.'&branch='.$this->mixedBranch;
        $this->assertContains($this->item['silverbc'], $items($this->get($base.'&metal='.$this->silver)->assertOk()));
        $this->assertNotContains($this->item['goldbc'], $items($this->get($base.'&metal='.$this->silver)));
        $this->assertContains($this->item['goldbc'], $items($this->get($base.'&metal='.Metal::GOLD)));
        $this->assertNotContains($this->item['silverbc'], $items($this->get($base.'&metal='.Metal::GOLD)));
        $this->assertNotSame($gold, $silver);
    }

    // ------------------------------------------------------------------ edit / view pages

    public function test_the_edit_and_view_pages_show_the_metal_read_only(): void
    {
        $sales = ['silver' => $this->salesReturn([$this->item['silver']], $this->silver), 'mixed' => $this->salesReturn([$this->item['gold'], $this->item['silver']], null)];
        $purchase = ['silver' => $this->purchaseReturn([$this->item['silver']], $this->silver), 'mixed' => $this->purchaseReturn([$this->item['gold'], $this->item['silver']], null)];

        foreach (['editsalesreturn' => $sales, 'viewsalesreturn' => $sales, 'editpurchasereturn' => $purchase, 'viewpurchasereturn' => $purchase] as $page => $ids) {
            $this->get('/'.$page.'?id='.$ids['silver'])->assertOk()
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertDontSee('documentmetalchange', false)
                ->assertDontSee('id="choosebranchmetalmodal"', false)
                ->assertDontSee('name="salesreturnmetal"', false)
                ->assertDontSee('name="purchasereturnmetal"', false);
            $this->get('/'.$page.'?id='.$ids['mixed'])->assertOk()->assertSee('Metal: Mixed');
        }

        // the edit pages offer only the return's metal and send it with the lookups
        $response = $this->get('/editsalesreturn?id='.$sales['silver'])->assertOk();
        [, $items] = $this->lineOptions($response, 'item_id');
        $this->assertContains($this->item['silver'], $items);
        $this->assertNotContains($this->item['gold'], $items);
        $this->assertStringContainsString('id: '.$this->silver.',', $response->getContent());
        $this->assertStringContainsString('data:{id:pid,type:ptype,metal:ejDocumentMetal.id}', $response->getContent());

        $response = $this->get('/editpurchasereturn?id='.$purchase['silver'])->assertOk();
        [$barcodes] = $this->lineOptions($response, 'productdetailsid');
        $this->assertContains($this->barcode['silver'], $barcodes);
        $this->assertNotContains($this->barcode['gold'], $barcodes);

        // an old return of several metals keeps today's list, and its lookups ask no metal
        $response = $this->get('/editsalesreturn?id='.$sales['mixed'])->assertOk();
        [, $items] = $this->lineOptions($response, 'item_id');
        $this->assertContains($this->item['silver'], $items);
        $this->assertContains($this->item['gold'], $items);
        $this->assertStringContainsString('id: "",', $response->getContent());
    }

    // ------------------------------------------------------------------ layout per metal

    public function test_a_silver_return_shows_its_metal_rate_instead_of_the_ounce_rate(): void
    {
        foreach (self::CREATE as $page => [$kind]) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver.'&party='.$this->party)->assertOk()
                ->assertViewHas($kind.'metalrate', 3.5)
                ->assertSee(Metal::label($this->silver).' rate (AED / pure g)')
                ->assertSee('name="metal_rate" id="'.$kind.'metalrate"', false)
                ->assertSee('value="3.5"', false)
                ->assertSee('data-metal="'.Metal::label($this->silver).'"', false)
                // the layout prices the lines at the box it finds by this class (window.ejDocumentMetalRateBox)
                ->assertSee('autonumericexchangerate ej-document-metal-rate', false)
                // Rate (Ounce): still posted, hidden, no longer required
                ->assertSeeInOrder(['id="'.$kind.'metalrate"', 'style="display:none"', 'Rate (Ounce)', 'name="metalozrate"'], false);
            $this->assertStringNotContainsString('required', $this->inputTag($response, 'metalozrate'), $page);
            $this->assertStringNotContainsString('required', $this->inputTag($response, 'metalgrate'), $page);
            $this->assertStringNotContainsString('readonly', $this->inputTag($response, $kind.'metalrate'), $page);
        }

        $sales = $this->salesReturn([$this->item['silver']], $this->silver, ['metal_rate' => 4.25]);
        $purchase = $this->purchaseReturn([$this->item['silver']], $this->silver, ['metal_rate' => 4.25]);
        foreach (['editsalesreturn' => [$sales, 'salesreturn'], 'editpurchasereturn' => [$purchase, 'purchasereturn']] as $page => [$id, $kind]) {
            $response = $this->get('/'.$page.'?id='.$id)->assertOk()->assertViewHas($kind.'metalrate', 4.25)
                ->assertSee('id="'.$kind.'metalrate"', false)->assertSee('value="4.25"', false)
                ->assertSeeInOrder(['id="'.$kind.'metalrate"', 'style="display:none"', 'Rate (Ounce)'], false);
            $this->assertStringNotContainsString('readonly', $this->inputTag($response, $kind.'metalrate'), $page);
        }
        foreach (['viewsalesreturn' => [$sales, 'salesreturn'], 'viewpurchasereturn' => [$purchase, 'purchasereturn']] as $page => [$id, $kind]) {
            $response = $this->get('/'.$page.'?id='.$id)->assertOk()->assertSee('value="4.25"', false);
            $this->assertStringContainsString('readonly', $this->inputTag($response, $kind.'metalrate'), $page);
        }
    }

    public function test_a_gold_or_mixed_return_keeps_the_ounce_rate(): void
    {
        foreach (self::CREATE as $page => [$kind]) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.Metal::GOLD.'&party='.$this->party)->assertOk()
                ->assertViewHas($kind.'metalrate', null)
                ->assertDontSee('id="'.$kind.'metalrate"', false)
                ->assertDontSee('autonumericexchangerate ej-document-metal-rate', false)
                ->assertSee('name="metalozrate" id="metalozrate"', false);
            $this->assertStringContainsString('required', $this->inputTag($response, 'metalozrate'), $page);
        }

        $mixed = $this->salesReturn([$this->item['gold'], $this->item['silver']], null);
        $response = $this->get('/editsalesreturn?id='.$mixed)->assertOk()->assertDontSee('id="salesreturnmetalrate"', false);
        $this->assertStringContainsString('required', $this->inputTag($response, 'metalozrate'));
    }

    public function test_the_classic_posts_store_the_chosen_metal_and_its_rate(): void
    {
        $lines = ['item_id' => [$this->item['silver']], 'productdesc' => ['RMC silver'], 'productpurity' => [0.92], 'productqty' => [1],
            'productgweight' => [100], 'productpweight' => [92], 'productunitmaking' => [0], 'producttotalmaking' => [78],
            'productsubtotal' => [400], 'productvat' => [0], 'producttotal' => [400], 'productbarcodeable' => [2],
            'subtotalamountshow' => 400, 'vatamountshow' => 0, 'totalamountshow' => 400, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 92];
        $head = ['party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'reason' => 'Other', 'metalozrate' => 0, 'metalgrate' => 0,
            'metalexchangerate' => 3.674, 'metal_rate' => 3.25];

        $this->post('/entersalesreturn?branch='.$this->mixedBranch, $head + $lines + ['salesreturnmetal' => $this->silver, 'salesreturntype' => 2, 'salesreturntax' => 2,
            'salesreturnrefnumber' => 'RMC-'.uniqid(), 'saveentersalesreturn' => '', 'entersalesreturnbranch' => $this->mixedBranch, 'exchangerateentersalesreturn' => 1])
            ->assertSessionMissing('swal');
        $row = DB::table('tbl_sales_return')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(3.25, (float) $row->metal_rate, 0.000001);

        $this->post('/enterpurchasereturn?branch='.$this->mixedBranch, $head + $lines + ['productdetailsid' => ['00'.$this->item['silver']], 'purchasereturnmetal' => $this->silver,
            'purchasereturntype' => 2, 'purchasereturntax' => 2, 'purchasereturnrefnumber' => 'RMC-'.uniqid(), 'savecreatepurchasereturn' => '',
            'createpurchasereturnbranch' => $this->mixedBranch, 'exchangeratecreatepurchasereturn' => 1])
            ->assertSessionMissing('swal');
        $row = DB::table('tbl_purchase_return')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertEqualsWithDelta(3.25, (float) $row->metal_rate, 0.000001);
    }

    // ------------------------------------------------------------------ the lists

    public function test_the_return_lists_have_a_metal_column_and_filter(): void
    {
        $lists = [
            'viewsalesreturns' => ['salesreturnmetalfilter', fn (array $items, ?int $metal, array $extra = []) => $this->salesReturn($items, $metal, $extra),
                fn (TestResponse $r) => collect($r->viewData('rows'))->mapWithKeys(fn ($row) => [(int) $row['row']->id => $row['metal']])->all(), '.concat(1 ? [14] : [])'],
            'viewpurchasereturns' => ['purchasereturnmetalfilter', fn (array $items, ?int $metal, array $extra = []) => $this->purchaseReturn($items, $metal, $extra),
                fn (TestResponse $r) => collect($r->viewData('purchasereturns'))->mapWithKeys(fn ($row) => [(int) $row->id => \App\Support\DocumentMetal::label($row->metal_type_id)])->all(), '.concat(1 ? [13] : [])'],
        ];

        foreach ($lists as $page => [$filter, $make, $metals, $export]) {
            $silver = $make([$this->item['silver']], $this->silver);
            $gold = $make([$this->item['gold']], Metal::GOLD);
            $mixed = $make([$this->item['gold'], $this->item['silver']], null);

            $all = $this->get('/'.$page)->assertOk()
                ->assertSee('id="'.$filter.'"', false)
                ->assertSee('<th>Metal</th>', false)
                ->assertSee('<option value="'.$this->silver.'" >'.Metal::label($this->silver).'</option>', false)
                ->assertSee('<option value="mixed" >Mixed</option>', false)
                ->assertSee($export, false)
                ->assertSee('<td>'.Metal::label($this->silver).'</td>', false);
            $this->assertSame(Metal::label($this->silver), $metals($all)[$silver], $page);
            $this->assertSame('Mixed', $metals($all)[$mixed], $page);

            $only = $metals($this->get('/'.$page.'?metal='.$this->silver)->assertOk());
            $this->assertArrayHasKey($silver, $only, $page);
            $this->assertArrayNotHasKey($gold, $only, $page);
            $this->assertArrayNotHasKey($mixed, $only, $page);

            $old = $metals($this->get('/'.$page.'?metal=mixed')->assertOk());
            $this->assertArrayHasKey($mixed, $old, $page);
            $this->assertArrayNotHasKey($silver, $old, $page);

            $this->assertArrayHasKey($gold, $metals($this->get('/'.$page.'?metal=abc')->assertOk()), $page);
        }
    }

    // ------------------------------------------------------------------ prints

    public function test_the_classic_purchase_return_print_names_the_metal_rate(): void
    {
        $silver = $this->purchaseReturn([$this->item['silver']], $this->silver, ['metal_rate' => 4, 'purchasereturntype' => 2]);
        $this->get('/billremovedpart?id='.$silver.'&type=2')->assertOk()
            ->assertSee(Metal::label($this->silver).' Rate @')->assertSee('AED 4.00/pure g', false)
            ->assertDontSee('Gold Rate @');

        $gold = $this->purchaseReturn([$this->item['gold']], Metal::GOLD, ['metalozrate' => self::OUNCE, 'purchasereturntype' => 2]);
        $this->get('/billremovedpart?id='.$gold.'&type=2')->assertOk()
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
     * The options of the line picker ($name[] select of the page's row template): barcode ids, and the item ids of the
     * plain "<id>" (a sales return's item list) / "00<id>" (a purchase return's non-barcode item) options.
     *
     * @return array{0: list<int>, 1: list<int>}
     */
    private function lineOptions(TestResponse $response, string $name): array
    {
        $this->assertSame(1, preg_match('/name="'.$name.'\[\]"[^>]*><option value="" disabled selected>Select Item<\/option>(.*?)<\/select>/s', $response->getContent(), $m), 'the line picker is missing');
        preg_match_all('/<option\s+value="(0*)(\d+)">/', $m[1], $options, PREG_SET_ORDER);
        $barcodes = $items = [];
        foreach ($options as $option) {
            if ($name === 'productdetailsid' && $option[1] === '') {
                $barcodes[] = (int) $option[2];
            } else {
                $items[] = (int) $option[2];
            }
        }

        return [$barcodes, $items];
    }

    /** A sales return of the Gold-and-Silver branch with one line per item. */
    private function salesReturn(array $items, ?int $metal, array $extra = []): int
    {
        $id = $this->row('tbl_sales_return', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1] + $extra);
        foreach ($items as $item) {
            $this->row('tbl_sales_return_details', ['salesreturn_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }

    /** A purchase return of the Gold-and-Silver branch with one line per item. */
    private function purchaseReturn(array $items, ?int $metal, array $extra = []): int
    {
        $id = $this->row('tbl_purchase_return', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1] + $extra);
        foreach ($items as $item) {
            $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }
}
