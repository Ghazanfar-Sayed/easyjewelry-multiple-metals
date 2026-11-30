<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One metal per purchase bill, Classic UI (phase 2a): the Branch → Metal type wizard
 * (modals/modalchoosebranchmetal) on Enter Bill / Enter Bill 1 / Enter Bill Wholesale, the "Metal: …"
 * badge (partials/document-metal-badge), the item list of the bill's metal (fetchselectitems()), the
 * read-only label on the edit pages, and the Metal column / filter of View Bills. A page that does not
 * opt in (invoices, expenses) keeps the plain choose-branch modal.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BillMetalClassicTest.php
 */
class BillMetalClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $silver;

    /** Trades Gold only. */
    private int $goldBranch;

    /** Trades Gold and Silver. */
    private int $mixedBranch;

    /** @var array<string, int> gold, silver */
    private array $item = [];

    /** @var array<string, string> gold, silver item codes */
    private array $code = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->silver = $this->row('tbl_metal_type', ['name' => 'BMC Silver '.uniqid(), 'rate' => 3.5]);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'BMC Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'BMC Mixed Branch']);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1, 'karat' => ''];
        foreach (['gold' => Metal::GOLD, 'silver' => $this->silver] as $key => $metal) {
            $this->code[$key] = 'BMC-'.strtoupper($key).'-'.uniqid();
            $this->item[$key] = $this->row('tbl_item', ['item_code' => $this->code[$key], 'description' => 'BMC '.$key, 'metal_type_id' => $metal] + $line);
        }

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

    // ------------------------------------------------------------------ the wizard

    public function test_an_enter_page_without_a_branch_opens_the_wizard_at_the_branch_step(): void
    {
        foreach (['enterbill', 'enterbill1', 'enterbillwholesale'] as $page) {
            $response = $this->get('/'.$page)->assertOk()
                ->assertSee('id="choosebranchmetalmodal"', false)
                ->assertSee('class="btn btn-outline-danger btnwizardbranch" type="button" style="width:100%" data-branch="'.$this->mixedBranch.'"', false)
                ->assertSee('1 Branch')->assertSee('2 Metal type')
                // the old modal is no longer opened by the page itself
                ->assertDontSee("$('#togopagemodalchoosebranch').val(\"".url('/'), false);

            $cfg = $this->wizard($response);
            $this->assertSame(0, $cfg['branch'], $page);
            // the branch → metals map: every branch with the metals it trades
            $this->assertSame([Metal::GOLD, $this->silver], array_column($cfg['metals'][(string) $this->mixedBranch], 'id'), $page);
            $this->assertSame([Metal::GOLD], array_column($cfg['metals'][(string) $this->goldBranch], 'id'), $page);
            $this->assertSame(Metal::label($this->silver), $cfg['metals'][(string) $this->mixedBranch][1]['name']);
            $this->assertSame('BMC Mixed Branch', $cfg['branchNames'][(string) $this->mixedBranch]);
        }

        // Enter Bill 1 goes to Enter Bill once the branch is picked, as the legacy page did
        $this->assertSame(url('/enterbill'), $this->wizard($this->get('/enterbill1'))['url']);
        $this->assertSame(url('/enterbill1'), $this->wizard($this->get('/enterbill1?branch='.$this->mixedBranch))['url']);
        $this->assertSame(url('/enterbillwholesale'), $this->wizard($this->get('/enterbillwholesale'))['url']);
    }

    public function test_a_branch_of_several_metals_without_a_metal_opens_on_the_metal_step(): void
    {
        foreach (['enterbill', 'enterbill1', 'enterbillwholesale'] as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch)->assertOk()
                ->assertViewHas('billmetalneeded', true)
                ->assertSee('id="choosebranchmetalmodal"', false)
                // no metal yet: no badge
                ->assertDontSee('documentmetalbadge', false);

            $cfg = $this->wizard($response);
            $this->assertSame($this->mixedBranch, $cfg['branch'], $page);
            $this->assertTrue($cfg['needed'], $page);
        }

        // an unknown metal is no metal
        $this->assertTrue($this->wizard($this->get('/enterbill?branch='.$this->mixedBranch.'&metal=999999'))['needed']);
    }

    public function test_a_chosen_metal_shows_the_badge_and_only_its_items(): void
    {
        foreach (['enterbill', 'enterbill1', 'enterbillwholesale'] as $page) {
            $response = $this->get('/'.$page.'?branch='.$this->mixedBranch.'&metal='.$this->silver)->assertOk()
                ->assertViewHas('billmetal', $this->silver)
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertSee('class="documentmetalchange small ml-1"', false)
                ->assertSee('<option value="'.$this->item['silver'].'">'.$this->code['silver'].'</option>', false);

            $this->assertContains($this->item['silver'], $this->lineItems($response), $page);
            $this->assertNotContains($this->item['gold'], $this->lineItems($response), $page);
            $this->assertFalse($this->wizard($response)['needed'], $page);
        }

        $gold = $this->get('/enterbill?branch='.$this->mixedBranch.'&metal='.Metal::GOLD)->assertOk();
        $this->assertContains($this->item['gold'], $this->lineItems($gold));
        $this->assertNotContains($this->item['silver'], $this->lineItems($gold));
    }

    public function test_a_branch_of_one_metal_takes_it_without_asking(): void
    {
        $response = $this->get('/enterbill1?branch='.$this->goldBranch)->assertOk()
            ->assertViewHas('billmetal', Metal::GOLD)->assertViewHas('billmetalneeded', false)
            ->assertSee('Metal: '.Metal::label(Metal::GOLD))
            // nothing to change to
            ->assertDontSee('class="documentmetalchange', false);

        $this->assertContains($this->item['gold'], $this->lineItems($response));
        $this->assertNotContains($this->item['silver'], $this->lineItems($response));
        $this->assertFalse($this->wizard($response)['needed']);
        // picked at the branch step, the script skips the metal step for a branch of one metal
        $this->assertCount(1, $this->wizard($response)['metals'][(string) $this->goldBranch]);
    }

    // ------------------------------------------------------------------ edit pages

    public function test_the_edit_pages_show_the_metal_read_only_and_its_items(): void
    {
        $silverBill = $this->bill([$this->item['silver']], $this->silver);
        $mixedBill = $this->bill([$this->item['gold'], $this->item['silver']], null);

        foreach (['editbill', 'editbillwholesale'] as $page) {
            $silver = $this->get('/'.$page.'?id='.$silverBill)->assertOk()
                ->assertSee('Metal: '.Metal::label($this->silver))
                ->assertDontSee('documentmetalchange', false)
                ->assertDontSee('id="choosebranchmetalmodal"', false);
            $this->assertContains($this->item['silver'], $this->lineItems($silver), $page);
            $this->assertNotContains($this->item['gold'], $this->lineItems($silver), $page);

            // an old bill of several metals keeps today's list
            $mixed = $this->get('/'.$page.'?id='.$mixedBill)->assertOk()->assertSee('Metal: Mixed');
            $this->assertContains($this->item['silver'], $this->lineItems($mixed), $page);
            $this->assertContains($this->item['gold'], $this->lineItems($mixed), $page);
        }
    }

    // ------------------------------------------------------------------ View Bills

    public function test_view_bills_has_a_metal_column_and_filter(): void
    {
        $silverBill = $this->bill([$this->item['silver']], $this->silver);
        $goldBill = $this->bill([$this->item['gold']], Metal::GOLD);
        $mixedBill = $this->bill([$this->item['gold'], $this->item['silver']], null);

        $ids = fn (TestResponse $r) => collect($r->viewData('rows'))->map(fn ($row) => (int) $row['bill']->id)->all();
        $metalOf = fn (TestResponse $r, int $id) => collect($r->viewData('rows'))->first(fn ($row) => (int) $row['bill']->id === $id)['metal'];

        $all = $this->get('/viewbills')->assertOk()
            ->assertSee('id="billmetalfilter"', false)
            ->assertSee('<th>Metal</th>', false)
            ->assertSee('<option value="'.$this->silver.'" >'.Metal::label($this->silver).'</option>', false)
            ->assertSee('<option value="mixed" >Mixed</option>', false);
        $this->assertContains($silverBill, $ids($all));
        $this->assertContains($mixedBill, $ids($all));
        $this->assertSame(Metal::label($this->silver), $metalOf($all, $silverBill));
        $this->assertSame('Mixed', $metalOf($all, $mixedBill));

        $silver = $this->get('/viewbills?metal='.$this->silver)->assertOk();
        $this->assertContains($silverBill, $ids($silver));
        $this->assertNotContains($goldBill, $ids($silver));
        $this->assertNotContains($mixedBill, $ids($silver));

        $mixed = $this->get('/viewbills?metal=mixed')->assertOk();
        $this->assertContains($mixedBill, $ids($mixed));
        $this->assertNotContains($silverBill, $ids($mixed));
        $this->assertNotContains($goldBill, $ids($mixed));

        // an unknown value is every bill
        $this->assertContains($goldBill, $ids($this->get('/viewbills?metal=abc')->assertOk()));
    }

    // ------------------------------------------------------------------ pages that do not opt in

    public function test_pages_that_do_not_opt_in_keep_the_choose_branch_modal(): void
    {
        $this->get('/createinvoice')->assertOk()
            ->assertDontSee('choosebranchmetalmodal', false)
            ->assertDontSee('documentmetalbadge', false)
            ->assertSee("$('#togopagemodalchoosebranch').val(\"".url('/createinvoice').'?branch=");', false)
            ->assertSee('id="choosebranchmodal"', false);

        $this->get('/enterexpense')->assertOk()
            ->assertDontSee('choosebranchmetalmodal', false)
            ->assertSee("$('#togopagemodalchoosebranch').val(\"".url('/enterexpense').'?branch=");', false);
    }

    // ------------------------------------------------------------------ helpers

    /** The wizard's settings (the `var cfg = {...};` of modals/modalchoosebranchmetal). */
    private function wizard(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/var cfg = (\{.*?\});\n/', $response->getContent(), $m), 'the wizard script is missing');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The item ids of the line picker (the item_id[] select of the page's row template — not the item lists
     * of the layout's global modals).
     *
     * @return list<int>
     */
    private function lineItems(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/name="item_id\[\]"[^>]*><option value="" disabled selected>Select Item<\/option>(.*?)<\/select>/s', $response->getContent(), $m), 'the line picker is missing');
        preg_match_all('/<option value="(\d+)">/', $m[1], $ids);

        return array_map('intval', $ids[1]);
    }

    /** A bill of the Gold-and-Silver branch with one line per item. */
    private function bill(array $items, ?int $metal): int
    {
        $id = $this->row('tbl_bill', ['branch' => $this->mixedBranch, 'metal_type_id' => $metal]);
        foreach ($items as $item) {
            $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $item, 'branch' => $this->mixedBranch]);
        }

        return $id;
    }
}
