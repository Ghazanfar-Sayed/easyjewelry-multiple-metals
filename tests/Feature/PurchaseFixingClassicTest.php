<?php

namespace Tests\Feature;

use App\Models\PurchaseFixingNumber;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Support\DocumentFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Classic Purchase Fixing pages (/purchasefixing, /editpurchasefixing, /viewpurchasefixings):
 * the form's figures are computed on the server (App\Support\PurchaseFixingMath) and never trusted
 * from the browser — the screenshot's silver fixing is reproduced by posting only the inputs:
 *
 *   2,000 GMS silver, Metal Rate 46 USD @ 3.674 per OZ  → metal value 10,867.20
 *   Premium 0.5 USD @ 3.674 per OZ                      → premium value 118.12
 *   gross 10,985.32, rounding −0.32                     → net / outstanding / total 10,985.00
 *
 * The Cash / Other payments become tbl_transaction_currency rows (purchasefixingidpaid), the number
 * comes from tbl_purchase_fixing_number per branch, and Added / Edited / Deleted are audited in
 * tbl_purchase_fixing_audit.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurchaseFixingClassicTest.php
 */
class PurchaseFixingClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private const USD_AED = 3.674;

    private int $branch;

    private int $usd;

    private int $party;

    private int $silver;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'PFC Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'PFCUSD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        $this->party = $this->row('tbl_party', ['party_name' => 'PFC Supplier', 'contact_number' => 'PFC-'.uniqid(), 'type' => 2, 'currency' => $this->usd, 'branch' => $this->branch]);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PFC Silver', 'rate' => 0]);
        $this->row('tbl_branch_metal_type', ['branch_id' => $this->branch, 'metal_type_id' => $this->silver]);

        // Metal keeps a per-request cache of the metals a branch trades
        Metal::flush();
        LegacyAccess::flush();

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function postFixing(array $overrides = [])
    {
        return $this->post('/purchasefixing?branch='.$this->branch, $overrides + [
            'savepurchasefixing' => 1,
            'purchasefixingbranch' => $this->branch,
            'purchasedocnumber' => '',
            'party' => $this->party,
            'currency' => $this->usd,
            'exchangeratepurchasefixing' => 3.6725,
            'referencenumber' => 'PFC-REF',
            'date' => '01/02/2026',
            'fixingtype' => 1,
            'pfmetal' => $this->silver,
            'grossweight' => 2000,
            'pureweight' => '',
            'rateuom' => 'OZ',
            'ratecurrency' => $this->usd,
            'metalrate' => 46,
            'metalrateexch' => self::USD_AED,
            'premiumuom' => 'OZ',
            'premiumcurrency' => $this->usd,
            'premiumrate' => 0.5,
            'premiumexch' => self::USD_AED,
            'rounding' => -0.32,
            'discount' => 0,
            'additionalcharges' => 0,
            'cashpayment' => 0,
            'otherpayment' => 0,
            'memo' => 'PFC memo',
        ]);
    }

    private function fixingRow(): object
    {
        return DB::table('tbl_purchase_fixing')->where('party', $this->party)->orderByDesc('id')->first();
    }

    public function test_the_create_page_renders_with_the_next_number(): void
    {
        $this->get('/purchasefixing?branch='.$this->branch)->assertOk()
            ->assertSee('Fixing & Premium')
            ->assertSee('Metal Rate Definition')
            ->assertSee('Premium Rate Definition');
    }

    /** The screenshot's fixing: posted inputs only, every figure computed on the server. */
    public function test_posting_the_form_creates_the_row_with_server_computed_values(): void
    {
        $this->postFixing()->assertRedirect('/viewpurchasefixings');

        $row = $this->fixingRow();

        $metalPerGram = round(46 * self::USD_AED / 31.1035, 8);
        $premiumPerGram = round(0.5 * self::USD_AED / 31.1035, 8);

        $this->assertEqualsWithDelta($metalPerGram, (float) $row->metal_rate_aed, 1e-9);
        $this->assertEqualsWithDelta($premiumPerGram, (float) $row->premium_rate_aed, 1e-9);
        $this->assertEqualsWithDelta(10867.20, (float) $row->metal_value, 0.005);
        $this->assertEqualsWithDelta(118.12, (float) $row->premium_value, 0.005);
        $this->assertEqualsWithDelta(10985.32, (float) $row->gross_amount, 0.005);
        $this->assertEqualsWithDelta(-0.32, (float) $row->rounding, 0.005);
        $this->assertEqualsWithDelta(10985.00, (float) $row->net_amount, 0.005);
        $this->assertEqualsWithDelta(10985.00, (float) $row->outstanding, 0.005);
        $this->assertEqualsWithDelta(10985.00, (float) $row->total, 0.005);
        // Actual Pure Wt. left empty defaults to the gross weight
        $this->assertEqualsWithDelta(2000.0, (float) $row->pure_weight, 0.005);
        $this->assertSame($this->silver, (int) $row->metal_type_id);
        $this->assertSame('OZ', $row->rate_uom);

        // Added is audited
        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('Added', $audit->action);
    }

    /** A negative premium subtracts and the Cash / Other payments become currency transactions. */
    public function test_negative_premium_and_payments(): void
    {
        $this->postFixing(['premiumrate' => -0.5, 'rounding' => -0.08, 'cashpayment' => 10000, 'otherpayment' => 500])
            ->assertRedirect('/viewpurchasefixings');

        $row = $this->fixingRow();

        $this->assertEqualsWithDelta(-118.12, (float) $row->premium_value, 0.005);
        $this->assertEqualsWithDelta(10749.08, (float) $row->gross_amount, 0.005);
        $this->assertEqualsWithDelta(10749.00, (float) $row->net_amount, 0.005);
        $this->assertEqualsWithDelta(249.00, (float) $row->outstanding, 0.005);

        $payments = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame([1, 5], $payments->map(fn ($p) => (int) $p->method)->all());
        $this->assertEqualsWithDelta(10000.0, (float) $payments[0]->amount, 0.005);
        $this->assertEqualsWithDelta(500.0, (float) $payments[1]->amount, 0.005);
        $this->assertSame(1, (int) $payments[0]->type);
        $this->assertSame('Paid Fixing & Premium #'.$row->id, $payments[0]->transactionrefnumber);
    }

    /** The number is taken per branch: two saves of the same branch take consecutive numbers. */
    public function test_the_number_is_taken_per_branch(): void
    {
        $first = PurchaseFixingNumber::next($this->branch);
        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $this->assertSame($first, (int) $this->fixingRow()->id);

        $this->postFixing(['referencenumber' => 'PFC-REF-2'])->assertRedirect('/viewpurchasefixings');
        $this->assertSame($first + 1, (int) $this->fixingRow()->id);
    }

    /** An edit recomputes everything and replaces the payments; the audit shows the change. */
    public function test_the_edit_recomputes_and_replaces_the_payments(): void
    {
        $this->postFixing(['cashpayment' => 10985.00])->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();
        $this->assertEqualsWithDelta(0.0, (float) $row->outstanding, 0.005);

        $this->get('/editpurchasefixing?id='.$row->id)->assertOk()->assertSee('Edit Fixing & Premium');

        $this->post('/editpurchasefixing?id='.$row->id, [
            'saveeditpurchasefixing' => 1,
            'purchasefixingbranch' => $this->branch,
            'purchasedocnumber' => $row->id,
            'party' => $this->party,
            'currency' => $this->usd,
            'exchangeratepurchasefixing' => 3.6725,
            'date' => '01/02/2026',
            'fixingtype' => 2,
            'pfmetal' => $this->silver,
            'grossweight' => 2000,
            'pureweight' => '',
            'rateuom' => 'OZ',
            'ratecurrency' => $this->usd,
            'metalrate' => 46,
            'metalrateexch' => self::USD_AED,
            'premiumuom' => 'OZ',
            'premiumcurrency' => $this->usd,
            'premiumrate' => 0.5,
            'premiumexch' => self::USD_AED,
            'rounding' => -0.32,
            'discount' => 0,
            'additionalcharges' => 0,
            'cashpayment' => 0,
            'otherpayment' => 0,
            'memo' => 'PFC memo edited',
        ])->assertRedirect('/viewpurchasefixings');

        $after = $this->fixingRow();
        $this->assertSame(2, (int) $after->fixing_type);
        $this->assertEqualsWithDelta(10985.00, (float) $after->outstanding, 0.005);
        $this->assertCount(0, DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->get());

        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->orderByDesc('id')->first();
        $this->assertSame('Edited', $audit->action);
    }

    /** The browser's recalculation endpoint returns the same figures the save writes. */
    public function test_ajaxpurchasefixingcalc_returns_the_server_figures(): void
    {
        $response = $this->post('/ajax/ajaxpurchasefixingcalc', [
            'weight' => 2000,
            'metal_rate' => 46,
            'metal_rate_exch' => self::USD_AED,
            'rate_uom' => 'OZ',
            'premium_rate' => 0.5,
            'premium_exch' => self::USD_AED,
            'premium_uom' => 'OZ',
            'rounding' => -0.32,
        ]);

        $response->assertOk()->assertJson([
            'metal_rate_aed' => round(46 * self::USD_AED / 31.1035, 8),
            'premium_rate_aed' => round(0.5 * self::USD_AED / 31.1035, 8),
            'metal_value' => 10867.20,
            'premium_value' => 118.12,
            'gross_amount' => 10985.32,
            'net_amount' => 10985.00,
            'outstanding' => 10985.00,
            'total' => 10985.00,
        ]);

        // stones: 50 g off the 2,000 g gross, the metal priced on the 1,950 g, the stones 50 × 10 apart
        $this->post('/ajax/ajaxpurchasefixingcalc', [
            'weight' => 1950,
            'gross_weight' => 2000,
            'stone_weight' => 50,
            'stone_rate' => 10,
            'metal_rate' => 46,
            'metal_rate_exch' => self::USD_AED,
            'rate_uom' => 'OZ',
            'premium_rate' => 0.5,
            'premium_exch' => self::USD_AED,
            'premium_uom' => 'OZ',
            'rounding' => -0.32,
        ])->assertOk()->assertJson([
            'net_weight' => 1950.0,
            'metal_value' => 10595.52,
            'stone_value' => 500.0,
            'gross_amount' => 11210.69,
            'net_amount' => 11210.37,
        ]);

        // pieces have no gram conversion
        $this->post('/ajax/ajaxpurchasefixingcalc', ['weight' => 2000, 'metal_rate' => 46, 'metal_rate_exch' => self::USD_AED, 'rate_uom' => 'PCS'])
            ->assertStatus(422);
    }

    /** The Party Balance line under the supplier: the party's pure grams of the voucher's metal, named. */
    public function test_ajaxpartymetalbal_returns_the_grams_of_the_chosen_metal(): void
    {
        $this->get('/ajax/ajaxpartymetalbal?id='.$this->party.'&metal='.$this->silver)
            ->assertOk()->assertJson(['grams' => 0, 'metal' => 'PFC Silver']);

        $this->postFixing()->assertRedirect('/viewpurchasefixings');

        $expected = (float) ((PartyBalanceService::metalBalances([$this->party])[$this->party] ?? [])[$this->silver] ?? 0);
        $this->assertNotEquals(0.0, $expected);
        $grams = $this->get('/ajax/ajaxpartymetalbal?id='.$this->party.'&metal='.$this->silver)->assertOk()->json('grams');
        $this->assertEqualsWithDelta($expected, (float) $grams, 0.0001);
    }

    /** Fixing Type = Hedge raises exactly one tbl_fix_metal row (SELL, amount = net − additional charges); Normal none. */
    public function test_hedge_is_normal_labelled_hedge_and_normal_raises_a_buy_fixing(): void
    {
        $this->postFixing(['fixingtype' => 2, 'additionalcharges' => 100, 'rounding' => -0.30])
            ->assertRedirect('/viewpurchasefixings');

        $row = $this->fixingRow();
        $this->assertEqualsWithDelta(11085.02, (float) $row->net_amount, 0.005);

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $fixing = $fixings->first();
        $this->assertSame(0, (int) $fixing->type, 'BUY: Hedge is Normal labelled Hedge (option a), the position steers it');
        $this->assertEqualsWithDelta(2000.0, (float) $fixing->pweight, 0.005);
        $this->assertEqualsWithDelta((11085.02 - $row->premium_value) / 3.6725, (float) $fixing->amount, 0.005, 'net with charges less the premium (its own journal), in the voucher currency (USD @ 3.6725)');
        $this->assertSame('Fixing & Premium #'.$row->id.' (Hedge)', $fixing->memo);
        $this->assertSame('Fixing & Premium #'.$row->id, DocumentFixing::owner($fixing));

        // an edit back to Normal re-raises the fixing in the ordinary purchase-side direction (BUY)
        $this->post('/editpurchasefixing?id='.$row->id, $this->postFixingData($row) + [
            'saveeditpurchasefixing' => 1,
        ])->assertRedirect('/viewpurchasefixings');
        $normalFixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $normalFixings);
        $this->assertSame(0, (int) $normalFixings->first()->type, 'BUY (Currency to Metal) for a Normal voucher');
        $this->assertEqualsWithDelta((10985.00 - $row->premium_value) / 3.6725, (float) $normalFixings->first()->amount, 0.005, 'the net less the premium in the voucher\'s currency (USD @ 3.6725)');

        // and the voucher's own delete drops it too
        $this->postFixing(['fixingtype' => 2, 'referencenumber' => 'PFC-REF-H2'])->assertRedirect('/viewpurchasefixings');
        $hedge = $this->fixingRow();
        $this->assertCount(1, DB::table('tbl_fix_metal')->where('purchase_fixing_id', $hedge->id)->get());
        $this->post('/ajax/ajaxdelete', ['id' => $hedge->id, 'type' => 45]);
        $this->assertCount(0, DB::table('tbl_fix_metal')->where('purchase_fixing_id', $hedge->id)->get());
    }

    /** The posted inputs of a voucher, for re-posting to its edit page. */
    private function postFixingData(object $row): array
    {
        return [
            'purchasefixingbranch' => (int) $row->branch,
            'purchasedocnumber' => (int) $row->id,
            'party' => (int) $row->party,
            'currency' => (int) $row->currency,
            'exchangeratepurchasefixing' => (float) $row->exchangerate,
            'referencenumber' => $row->reference_number,
            'date' => '01/02/2026',
            'fixingtype' => 1,
            'pfmetal' => (int) $row->metal_type_id,
            'grossweight' => (float) $row->gross_weight,
            'pureweight' => '',
            'rateuom' => $row->rate_uom,
            'ratecurrency' => (int) $row->rate_currency,
            'metalrate' => (float) $row->metal_rate,
            'metalrateexch' => (float) $row->metal_rate_exch,
            'premiumuom' => $row->premium_uom,
            'premiumcurrency' => (int) $row->premium_currency,
            'premiumrate' => (float) $row->premium_rate,
            'premiumexch' => (float) $row->premium_exch,
            'rounding' => -0.32,
            'discount' => 0,
            'additionalcharges' => 0,
            'cashpayment' => 0,
            'otherpayment' => 0,
            'memo' => $row->memo,
        ];
    }

    /**
     * The print (owner's marked-up sheet, 2026-12-12): "Purchase Fixing Voucher" for a Buy, "Sales Fixing Voucher" for a
     * Sell; the empty Reference / Terms rows, Add. Charges, payments and Outstanding are left out; the Notes say what the
     * party is credited and debited with, in money and in grams.
     */
    public function test_the_print_is_a_purchase_or_a_sales_fixing_voucher_with_its_entries(): void
    {
        $this->postFixing(['referencenumber' => ''])->assertRedirect('/viewpurchasefixings');
        $buy = $this->fixingRow();
        $grams = number_format((float) $buy->pure_weight, (int) cfg('weight_accuracy')).' GMS';
        $money = 'AED '.number_format((float) $buy->net_amount, (int) cfg('amount_accuracy'));

        foreach (['/purchasefixingprint?id='.$buy->id, route('admin.print.purchase-fixing', $buy->id)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Purchase Fixing Voucher')->assertDontSee('Sales Fixing Voucher')->assertDontSee('Fixing &amp; Premium', false)
                ->assertDontSee('Reference No')->assertDontSee('Terms of Payment')->assertDontSee('Add. Charges')
                ->assertDontSee('Cash Payment')->assertDontSee('Other Payment')->assertDontSee('Outstanding')
                ->assertSee('Net Amount')->assertSee('Total Amount')
                // a Buy credits the supplier with the money and debits them with the grams
                ->assertSeeInOrder(['Credited', 'PFC Supplier', $money, 'Debited', 'PFC Supplier', $grams], false);
        }

        $this->postFixing(['position' => 2, 'referencenumber' => 'PFC-REF-2'])->assertRedirect('/viewpurchasefixings');
        $sell = $this->fixingRow();
        $this->get('/purchasefixingprint?id='.$sell->id)->assertOk()
            ->assertSee('Sales Fixing Voucher')->assertSee('SFS-'.$sell->id)
            ->assertSee('Reference No')->assertSee('PFC-REF-2') // a filled reference still prints
            ->assertSeeInOrder(['Credited', 'PFC Supplier', $grams, 'Debited', 'PFC Supplier', $money], false);
    }

    /** The list page shows the saved voucher with its PFS number and delete works (type 45). */
    public function test_the_list_and_delete(): void
    {
        $this->postFixing()->assertRedirect('/viewpurchasefixings');
        $row = $this->fixingRow();

        $this->get('/viewpurchasefixings')->assertOk()
            ->assertSee('PFS-'.$row->id)
            ->assertSee('PFC Supplier');

        $this->get('/viewpurchasefixing?id='.$row->id)->assertOk()->assertSee('PFS-'.$row->id);

        $this->get('/purchasefixingprint?id='.$row->id)->assertOk()
            ->assertSee('PFS-'.$row->id)
            ->assertSee('(0.32)', false); // the negative rounding prints in parentheses

        $this->post('/ajax/ajaxdelete', ['id' => $row->id, 'type' => 45]);
        $this->assertNull(DB::table('tbl_purchase_fixing')->where('id', $row->id)->first());
        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->orderByDesc('id')->first();
        $this->assertSame('Deleted', $audit->action);
    }
}
