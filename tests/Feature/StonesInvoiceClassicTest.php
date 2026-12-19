<?php

namespace Tests\Feature;

use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones on a Classic sales invoice (App\Support\Stones, App\Support\ClassicInvoiceInput): one line of 100 g gross with
 * 5 g of stones at 50 AED/g (stone value 250), purity 1, making 500, Rate (Ounce) 2,000 — the gold is valued on the
 * 95 g net, the stones are stored on the line and the header, never taxed, and are part of the header total making
 * (the money an Unfix party pays; what a hedge's fixing leaves out). Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesInvoiceClassicTest.php
 */
class StonesInvoiceClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private const RATE = 2000;

    private const MAKING = 500;

    private const GROSS = 100;

    private const STONE_WEIGHT = 5;

    private const STONE_RATE = 50;

    private const STONE_VALUE = 250;

    private int $home;

    private int $item;

    private int $salesman;

    private float $metal;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', 1)->firstOrFail());

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        // no karat: the line is priced at the page's own Rate (Ounce) formula
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'STN'.uniqid(), 'description' => 'STN ring', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 1]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'STN Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->metal = InvoiceMath::amount(InvoiceMath::retailMetalValue(self::GROSS - self::STONE_WEIGHT, self::RATE, 1));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_a_fix_invoice_stores_its_stones_values_the_gold_on_the_net_weight_and_taxes_no_stones(): void
    {
        $invoice = $this->createInvoice(2, 2, self::RATE);
        $line = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->first();

        $this->assertEqualsWithDelta(self::STONE_WEIGHT, (float) $line->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(self::STONE_RATE, (float) $line->stone_rate, 0.00001);
        $this->assertEqualsWithDelta(self::STONE_VALUE, (float) $line->stone_value, 0.005, 'stone value = 5 g × 50');
        $this->assertEqualsWithDelta(95.0, (float) $line->pweight, 0.0005, 'pure weight from the net 95 g (the post said 100)');
        $this->assertEqualsWithDelta(self::MAKING, (float) $line->totalmaking, 0.005, 'making = subtotal − metal − stones');
        $vat = InvoiceMath::amount((self::MAKING + $this->metal) * 0.05);
        $this->assertEqualsWithDelta($vat, (float) $line->vat, 0.005, 'VAT on subtotal − stones');

        $this->assertEqualsWithDelta(self::STONE_WEIGHT, (float) $invoice->totalstoneweight, 0.0005);
        $this->assertEqualsWithDelta(self::STONE_VALUE, (float) $invoice->totalstonevalue, 0.005);
        $this->assertEqualsWithDelta($vat, (float) $invoice->vat, 0.005);
        $this->assertEqualsWithDelta(self::MAKING * 1.05 + self::STONE_VALUE, (float) $invoice->totalmaking, 0.005, 'total making = making + its VAT + the stones');

        // the print shows the stones
        $this->get('/invoice?id='.$invoice->id)->assertOk()->assertSee('Stone Wt');
    }

    public function test_an_unfix_invoice_party_pays_the_stones_with_the_making(): void
    {
        $invoice = $this->createInvoice(HedgeFixing::UNFIX, 2, 0);

        $this->assertEqualsWithDelta(25.0, (float) $invoice->vat, 0.005, 'VAT on the making only, none on the stones');
        $this->assertEqualsWithDelta(775.0, (float) $invoice->totalmaking, 0.005, 'making 500 + VAT 25 + stones 250');
        BalanceCache::flush();
        $this->assertEqualsWithDelta(775.0, abs((float) fetchpartbal((int) $invoice->party)[2]), 0.01, 'the party owes the making, its VAT and the stones');
    }

    public function test_a_hedged_invoice_fixes_the_metal_value_only(): void
    {
        $invoice = $this->createInvoice(HedgeFixing::UNFIX, HedgeFixing::HEDGE, self::RATE);

        $this->assertEqualsWithDelta(25.0, (float) $invoice->vat, 0.005);
        $this->assertEqualsWithDelta(775.0, (float) $invoice->totalmaking, 0.005);
        $this->assertEqualsWithDelta($this->metal, (float) DB::table('tbl_fix_metal')->where('invoice_id', $invoice->id)->sum('amount'), 0.01,
            'the fixing carries the metal value, not the stones');
    }

    public function test_a_non_barcode_sale_takes_its_stones_out_of_stock_and_a_delete_puts_them_back(): void
    {
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item, 'branch' => $this->home, 'rem_qty' => 10, 'rem_gweight' => 1000, 'rem_pweight' => 1000,
            'unitmaking' => 0, 'rem_stone_weight' => 10, 'rem_stone_value' => 400]);

        $invoice = $this->createInvoice(2, 2, self::RATE);
        $stock = DB::table('tbl_item_nonbarcode')->where('item_id', $this->item)->where('branch', $this->home)->first();
        $this->assertEqualsWithDelta(5.0, (float) $stock->rem_stone_weight, 0.0005, '5 g of stones sold');
        $this->assertEqualsWithDelta(200.0, (float) $stock->rem_stone_value, 0.005, 'at the average cost of 40 / g');

        $this->postJson('/ajax/ajaxdelete', ['id' => $invoice->id, 'type' => 9, 'void_reason' => 'STN test'])->assertOk();
        $stock = DB::table('tbl_item_nonbarcode')->where('item_id', $this->item)->where('branch', $this->home)->first();
        $this->assertEqualsWithDelta(10.0, (float) $stock->rem_stone_weight, 0.0005, 'the stones are back');
        $this->assertEqualsWithDelta(400.0, (float) $stock->rem_stone_value, 0.005);
    }

    public function test_a_barcode_with_stones_answers_its_stone_weight_and_cost_rate(): void
    {
        $barcode = $this->row('tbl_item_barcode', ['item_id' => $this->item, 'barcode' => 'STN-'.uniqid(), 'description' => 'STN ring', 'purity' => 1,
            'gweight' => 20, 'pweight' => 18, 'stone_weight' => 2, 'stone_value' => 120, 'branch' => $this->home, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);

        $this->getJson('/ajax/ajaxedit?type=8&id='.$barcode)->assertOk()
            ->assertJsonPath('stone_weight', fn ($weight) => abs((float) $weight - 2) < 0.0005)
            ->assertJsonPath('stone_rate', fn ($rate) => abs((float) $rate - 60) < 0.00001);
    }

    /** Post /createinvoice with the stone line (the browser's figures; the server works them out again) and return the stored header. */
    private function createInvoice(int $type, int $hedge, float $rate): object
    {
        $party = $this->row('tbl_party', ['party_name' => 'STN '.uniqid(), 'type' => 1, 'contact_number' => 'STN-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'country' => 'AE']);
        $metal = $rate > 0 ? $this->metal : 0.0;
        $subtotal = $metal + self::MAKING + self::STONE_VALUE;

        $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
            'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => $rate,
            'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => self::GROSS, 'totalpweightshow' => self::GROSS,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => 0, 'totalamountshow' => $subtotal,
            'productdetailsid' => [0], 'item_id' => [$this->item], 'productdesc' => ['STN line'], 'productpurity' => [1], 'productqty' => [1],
            'productgweight' => [self::GROSS], 'productpweight' => [self::GROSS], 'productunitmaking' => [0], 'producttotalmaking' => [0],
            'productsubtotal' => [$subtotal], 'productvat' => [0], 'producttotal' => [$subtotal], 'productbarcodeable' => [2],
            'productstoneweight' => [self::STONE_WEIGHT], 'productstonerate' => [self::STONE_RATE], 'productstonevalue' => [999],
        ])->assertRedirect();

        $invoice = DB::table('tbl_invoice')->where('party', $party)->first();
        $this->assertNotNull($invoice, 'the invoice was saved');

        return $invoice;
    }
}
