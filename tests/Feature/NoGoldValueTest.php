<?php

namespace Tests\Feature;

use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\HedgeFixing;
use App\Support\InvoiceTemplate;
use App\Support\NoGoldValue;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * "Don't use gold value" on the wholesale invoice and purchase bill (App\Support\NoGoldValue): on an
 * Unfix W/O Hedge document the lines carry the making only, Rate (Ounce) / Rate (g) are still stored,
 * and the prints state the gold price per ounce and per gram with a "Gold value not included" note.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/NoGoldValueTest.php
 */
class NoGoldValueTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 4232.92;

    private const FX = 3.674;

    private const NOTE = 'Gold value not included';

    private User $admin;

    private int $home;

    private int $item;

    private int $customer;

    private int $supplier;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'usd_aed_rate' => self::FX, 'grams_per_ounce_rate' => 31.1035]);
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'NGV-CHAIN', 'description' => 'NGV chain', 'standard_purity' => 0.92, 'actual_purity' => 0.92, 'barcodeable' => 2, 'taxable' => 1]);
        $this->customer = $this->row('tbl_party', ['party_name' => 'NGV Customer', 'type' => 1, 'contact_number' => 'NGV-C', 'currency' => 1, 'branch' => $this->home]);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'NGV Supplier', 'type' => 2, 'contact_number' => 'NGV-S', 'currency' => 1, 'branch' => $this->home]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'NGV Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        InvoiceTemplate::flush();

        parent::tearDown();
    }

    public function test_the_switch_exists_only_on_unfix_without_hedge(): void
    {
        $this->assertTrue(NoGoldValue::applies(HedgeFixing::UNFIX, HedgeFixing::WITHOUT));
        $this->assertFalse(NoGoldValue::applies(HedgeFixing::UNFIX, HedgeFixing::HEDGE));
        $this->assertFalse(NoGoldValue::applies(HedgeFixing::FIX, HedgeFixing::WITHOUT));
        $this->assertSame(1, NoGoldValue::forSave('1', '1', '2'));
        $this->assertSame(0, NoGoldValue::forSave('1', '2', '2'), 'a Fix document keeps its gold value');
        $this->assertSame(0, NoGoldValue::forSave(false, '1', '2'), 'switched off');
    }

    public function test_the_wholesale_invoice_lines_carry_the_making_only(): void
    {
        $metal = InvoiceMath::wholesaleMetalValue(92, self::OZ, self::FX);
        $this->assertGreaterThan(0, $metal);

        $line = fn (array $header) => array_values(InvoiceMath::recompute($header + [
            'metalozrate' => self::OZ, 'metalexchangerate' => self::FX, 'exchangerate' => 1, 'invoicetax' => 2, 'karatrates' => false, 'roundingamount' => 0,
            'items' => ['a' => ['item_id' => $this->item, 'taxable' => 1, 'karat' => '', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 100, 'unitmaking' => 10, 'totalmaking' => 1000]],
        ], InvoiceMath::WHOLESALE)['items'])[0];

        $unfix = $line(['invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, NoGoldValue::FIELD => true]);
        $this->assertEqualsWithDelta(1000.0, InvoiceMath::num($unfix['subtotal']), 0.005, 'Unfix W/O Hedge without gold value: the making only');

        $withGold = $line(['invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, NoGoldValue::FIELD => false]);
        $this->assertEqualsWithDelta(1000 + $metal, InvoiceMath::num($withGold['subtotal']), 0.01, 'switched off: the gold value as before');

        $fix = $line(['invoicetype' => HedgeFixing::FIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, NoGoldValue::FIELD => true]);
        $this->assertEqualsWithDelta(1000 + $metal, InvoiceMath::num($fix['subtotal']), 0.01, 'a Fix invoice ignores the switch');
    }

    public function test_the_wholesale_bill_lines_carry_the_making_only(): void
    {
        $line = ['purity' => 0.92, 'quantity' => 1, 'gweight' => 100, 'totalmaking' => 1000, 'taxable' => 1, 'karat' => ''];
        $header = ['billtax' => 2, 'metalozrate' => self::OZ, 'exchangerate' => 1, 'karatrates' => false];

        $without = BillMath::recomputeLine($line, $header + [NoGoldValue::FIELD => true], BillMath::WHOLESALE, false);
        $this->assertEqualsWithDelta(1000.0, (float) $without['subtotal'], 0.005);

        $with = BillMath::recomputeLine($line, $header, BillMath::WHOLESALE, false);
        $this->assertGreaterThan(1000.0, (float) $with['subtotal']);
    }

    public function test_the_classic_wholesale_invoice_stores_the_switch_and_keeps_the_rates(): void
    {
        $this->post('/createinvoicewholesale', $this->invoiceForm([NoGoldValue::FIELD => 1]))->assertRedirect();
        $invoice = DB::table('tbl_invoice')->where('party', $this->customer)->orderByDesc('id')->first();

        $this->assertSame(1, (int) $invoice->no_gold_value);
        $this->assertEqualsWithDelta(1000.0, (float) $invoice->subtotal, 0.005, 'the server keeps the making only');
        $this->assertEqualsWithDelta(self::OZ, (float) $invoice->metalozrate, 0.005, 'Rate (Ounce) is still stored');

        // posted on a Fix invoice the switch is ignored
        $this->post('/createinvoicewholesale', $this->invoiceForm([NoGoldValue::FIELD => 1, 'invoicetype' => HedgeFixing::FIX]))->assertRedirect();
        $fix = DB::table('tbl_invoice')->where('party', $this->customer)->orderByDesc('id')->first();
        $this->assertSame(0, (int) $fix->no_gold_value);
        $this->assertGreaterThan(1000.0, (float) $fix->subtotal);
    }

    public function test_the_classic_wholesale_bill_stores_the_switch(): void
    {
        $this->post('/enterbillwholesale?branch='.$this->home, $this->billForm([NoGoldValue::FIELD => 1]))->assertRedirect();
        $this->assertSame(1, (int) DB::table('tbl_bill')->where('party', $this->supplier)->orderByDesc('id')->value('no_gold_value'));

        $this->post('/enterbillwholesale?branch='.$this->home, $this->billForm([NoGoldValue::FIELD => 1, 'billtype' => HedgeFixing::FIX]))->assertRedirect();
        $this->assertSame(0, (int) DB::table('tbl_bill')->where('party', $this->supplier)->orderByDesc('id')->value('no_gold_value'));
    }

    public function test_the_wholesale_prints_state_the_gold_rate_per_ounce_and_gram_and_the_note(): void
    {
        $invoice = $this->document('invoice', 1);
        $bill = $this->document('bill', 1);
        $gram = 'AED '.number_format(round(self::OZ / 31.1035 * self::FX, 2), 2).'/g';

        foreach (['/invoice?id='.$invoice.'&layout=wholesale', '/admin/print/invoice/'.$invoice.'?layout=wholesale&template=off',
            '/bill?id='.$bill.'&layout=wholesale', '/admin/print/bill/'.$bill.'?layout=wholesale'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee(self::NOTE, false)
                ->assertSee('Gold Rate @', false)
                ->assertSee(number_format(self::OZ, 2).'/Oz', false)
                ->assertSee($gram, false);
        }

        // a document with its gold value prints no note
        $this->get('/invoice?id='.$this->document('invoice', 0).'&layout=wholesale')->assertOk()->assertDontSee(self::NOTE, false);
        $this->get('/admin/print/bill/'.$this->document('bill', 0).'?layout=wholesale')->assertOk()->assertDontSee(self::NOTE, false);
    }

    // ------------------------------------------------------------------ helpers

    /** The classic wholesale invoice post: Unfix W/O Hedge, one tax-free line of 100 g at 92 %, making 1,000. */
    private function invoiceForm(array $extra = []): array
    {
        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $this->customer, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => self::OZ, 'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OZ, self::FX), 'metalexchangerate' => self::FX,
            'invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'invoicenumber' => (int) DB::table('tbl_invoice_number')->value('branch_'.$this->home),
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['NGV chain'],
            'productpurity' => [0.92], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [92],
            'productunitmaking' => [10], 'producttotalmaking' => [1000], 'productsubtotal' => [1000], 'productvat' => [0], 'producttotal' => [1000],
            'subtotalamountshow' => 1000, 'vatamountshow' => 0, 'totalamountshow' => 1000, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 92,
        ];
    }

    /** The classic wholesale bill post: Unfix W/O Hedge, one tax-free line, making 1,000 (the page's figures). */
    private function billForm(array $extra = []): array
    {
        return $extra + [
            'date' => date('d/m/Y'), 'party' => $this->supplier, 'currency' => 1, 'metalozrate' => self::OZ,
            'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OZ, self::FX), 'metalexchangerate' => self::FX, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 92,
            'subtotalamountshow' => 1000, 'vatamountshow' => 0, 'totalamountshow' => 1000,
            'item_id' => [$this->item], 'productdesc' => ['NGV chain'], 'productpurity' => [0.92], 'productqty' => [1], 'productgweight' => [100],
            'productpweight' => [92], 'productunitmaking' => [10], 'producttotalmaking' => [1000],
            'productsubtotal' => [1000], 'productvat' => [0], 'producttotal' => [1000], 'productbarcodeable' => [2],
            'saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2, 'billrefnumber' => 'NGV-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid,
        ];
    }

    /** A saved Unfix W/O Hedge wholesale invoice / bill, making 1,000, with or without its gold value. */
    private function document(string $kind, int $noGoldValue): int
    {
        $amounts = $noGoldValue ? 1000 : 1000 + InvoiceMath::wholesaleMetalValue(92, self::OZ, self::FX);
        $header = [$kind.'type' => HedgeFixing::UNFIX, $kind.'hedgetype' => HedgeFixing::WITHOUT, $kind.'tax' => 2, 'date' => date('Y-m-d'),
            'party' => $kind === 'bill' ? $this->supplier : $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ, 'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OZ, self::FX), 'metalexchangerate' => self::FX,
            'totalquantity' => 1, 'totalgweight' => 100, 'totalpweight' => 92, 'subtotal' => $amounts, 'vat' => 0, 'total' => $amounts,
            'subtotalmaking' => 1000, 'totalmaking' => 1000, 'roundoff' => 0, 'branch' => $this->home, $kind.'refnumber' => 'NGV-'.uniqid(),
            NoGoldValue::FIELD => $noGoldValue];
        $id = $this->row('tbl_'.$kind, $header);
        $this->row('tbl_'.$kind.'_details', [$kind.'_id' => $id, 'item_id' => $this->item, 'description' => 'NGV chain', 'quantity' => 1, 'gweight' => 100, 'purity' => 0.92,
            'pweight' => 92, 'unitmaking' => 10, 'subtotal' => $amounts, 'vat' => 0, 'total' => $amounts, 'totalmaking' => 1000, 'branch' => $this->home,
            'vat_code' => 'ZR', 'vat_rate' => 0] + ($kind === 'invoice' ? ['item_details_id' => 0] : []));

        return $id;
    }
}
