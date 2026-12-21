<?php

namespace Tests\Feature;

use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClassicDocumentInput;
use App\Support\ClosingDate;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The WinGold-style "Item Details" pop-up of the Classic bill and invoice lines (partials/item-details-modal): every
 * entry / edit page carries it and a gem button on its line rows, the Stone Rate / Stone Value left the visible table
 * as hidden inputs that still post, and the making is per GROSS gram (stones included): a Classic bill line with stones
 * stores unit making = total making ÷ gross weight (ClassicDocumentInput), a Classic invoice line the same (InvoiceMath).
 * Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesItemDetailsClassicTest.php
 */
class StonesItemDetailsClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    protected int $branch;

    /** @var array<string, int> gold (non-barcode, purity 0.92), plain (non-barcode, purity 1, no karat) */
    protected array $item = [];

    protected int $supplier;

    protected int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $this->branch = (int) DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->value('id');
        DB::table('tbl_branch_metal_type')->where('branch_id', $this->branch)->delete();
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => (int) DB::table('tbl_invoice')->max('id') + 1]);

        $line = ['taxable' => 1, 'karat' => '', 'metal_type_id' => Metal::GOLD, 'barcodeable' => 2];
        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'SID-GOLD-'.uniqid(), 'description' => 'SID gold', 'standard_purity' => 0.92, 'actual_purity' => 0.92] + $line),
            'plain' => $this->row('tbl_item', ['item_code' => 'SID-PLAIN-'.uniqid(), 'description' => 'SID ring', 'standard_purity' => 1, 'actual_purity' => 1] + $line),
        ];
        foreach ($this->item as $id) {
            $this->row('tbl_item_nonbarcode', ['item_id' => $id, 'branch' => $this->branch, 'rem_qty' => 10, 'rem_gweight' => 1000, 'rem_pweight' => 1000,
                'unitmaking' => 0, 'rem_stone_weight' => 10, 'rem_stone_value' => 400]);
        }

        $this->supplier = $this->row('tbl_party', ['party_name' => 'SID Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'SID-'.uniqid(),
            'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'SID Salesman', 'branch' => $this->branch, 'active' => 1]);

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

    public function test_every_classic_bill_and_invoice_entry_page_carries_the_item_details_pop_up(): void
    {
        foreach ($this->linePages() as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="ejItemDetailsModal"', false)
                ->assertSee('Weight / Quantity')
                ->assertSee('No VAT on stones')
                // the gem button on every line row, and the pop-up opening once an item is chosen
                ->assertSee('ej-item-details-open', false)
                ->assertSee('window.ejItemDetails.autoOpen(tbody)', false)
                // Stone Wt stays on the line; Stone Rate / Stone Value are hidden inputs there, still posted
                ->assertSee('<th>Stone Wt</th>', false)
                ->assertDontSee('<th>Stone Rate', false)
                ->assertDontSee('<th>Stone Value</th>', false)
                ->assertSee('name="productstonerate[]" autocomplete="off" tabindex="-1" style="display:none"', false)
                ->assertSee('name="productstonevalue[]" autocomplete="off" tabindex="-1" readonly style="display:none"', false)
                ->assertSee('pstonevaluehint', false);
        }
    }

    public function test_the_classic_enterbill_post_stores_the_unit_making_per_gross_gram_and_the_stones(): void
    {
        $billId = $this->postBill();

        $details = DB::table('tbl_bill_details')->where('bill_id', $billId)->orderBy('id')->get();
        $making = $this->billMaking();
        $this->assertEqualsWithDelta(5, (float) $details[0]->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $details[0]->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $details[0]->stone_value, 0.005);
        $this->assertEqualsWithDelta(87.4, (float) $details[0]->pweight, 0.0005);
        $this->assertEqualsWithDelta($making, (float) $details[0]->totalmaking, 0.005, 'the total making stays as posted');
        $this->assertEqualsWithDelta(round($making / 100, 2), (float) $details[0]->unitmaking, 0.005, 'unit making = making ÷ the 100 g gross (the browser said 999)');
        // a line without stones keeps the unit making the page posted
        $this->assertEqualsWithDelta(7, (float) $details[1]->unitmaking, 0.005);
    }

    public function test_classic_document_input_puts_the_unit_making_per_gross_gram_in_the_request(): void
    {
        $request = Request::create('/enterbill', 'POST', [
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 1, 'exchangerateenterbill' => 1,
            'item_id' => [$this->item['gold'], $this->item['gold']], 'productpurity' => [0.92, 0.92],
            'productgweight' => ['1,000', 10], 'productpweight' => [0, 9.2], 'producttotalmaking' => ['10,000', 100], 'productunitmaking' => [999, 10],
            'productstoneweight' => [20, 0], 'productstonerate' => [10, 0], 'productsubtotal' => [50000, 1000], 'productvat' => [0, 0], 'producttotal' => [0, 0],
        ]);

        ClassicDocumentInput::normalize($request, 'bill', 'exchangerateenterbill');

        $this->assertSame(['10', '10'], array_map(fn ($value) => (string) (float) $value, $request->input('productunitmaking')),
            '10,000 ÷ 1,000 g gross = 10 per gram, stones included; the stone-free line keeps its 10');
        $this->assertEqualsWithDelta(980 * 0.92, (float) $request->input('productpweight')[0], 0.0005);
    }

    public function test_a_classic_invoice_with_stones_stores_the_unit_making_per_gross_gram(): void
    {
        $metal = InvoiceMath::amount(InvoiceMath::retailMetalValue(95, self::OUNCE, 1));
        $party = $this->row('tbl_party', ['party_name' => 'SID Customer '.uniqid(), 'type' => 1, 'contact_number' => 'SID-'.uniqid(), 'currency' => 1,
            'branch' => $this->branch, 'country' => 'AE']);

        $this->postInvoice($party, $metal + 500 + 250);

        $invoice = DB::table('tbl_invoice')->where('party', $party)->first();
        $this->assertNotNull($invoice, 'the Classic post saved no invoice');
        $line = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->first();
        $this->assertEqualsWithDelta(5, (float) $line->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $line->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $line->stone_value, 0.005);
        $this->assertEqualsWithDelta(500, (float) $line->totalmaking, 0.005);
        $this->assertEqualsWithDelta(round(500 / 100, 2), (float) $line->unitmaking, 0.005, 'unit making = making ÷ the 100 g gross');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The ten Classic pages with bill / invoice line rows (editinvoice1 / editinvoice2 have none), the edit pages on a
     * bill and an invoice posted here.
     *
     * @return list<string>
     */
    protected function linePages(): array
    {
        $billId = $this->postBill();
        $party = $this->row('tbl_party', ['party_name' => 'SID Customer '.uniqid(), 'type' => 1, 'contact_number' => 'SID-'.uniqid(), 'currency' => 1,
            'branch' => $this->branch, 'country' => 'AE']);
        $this->postInvoice($party, InvoiceMath::amount(InvoiceMath::retailMetalValue(95, self::OUNCE, 1)) + 750);
        $invoiceId = (int) DB::table('tbl_invoice')->where('party', $party)->value('id');
        $query = '?branch='.$this->branch.'&metal='.Metal::GOLD;

        return [
            '/enterbill'.$query, '/enterbill1'.$query, '/enterbillwholesale'.$query,
            '/editbill?id='.$billId, '/editbillwholesale?id='.$billId,
            '/createinvoice'.$query, '/createinvoice1'.$query, '/createinvoice2'.$query, '/createinvoicewholesale'.$query,
            '/editinvoice?id='.$invoiceId,
        ];
    }

    /** The making of the first line of postBill(): 20,000 − the metal of 87.4 pure g − 250 of stones. */
    private function billMaking(): float
    {
        return round(20000 - BillMath::metalValue(87.4, self::OUNCE, 1, true) - 250, 2);
    }

    /** Post /enterbill: 100 g with 5 g of stones at 50 / g, and 10 g without stones; returns the bill id. */
    private function postBill(): int
    {
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $making = $this->billMaking();

        $this->post('/enterbill?branch='.$this->branch, [
            'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => $this->branch, 'billmetal' => Metal::GOLD,
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 1, 'billrefnumber' => 'SID-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->supplier, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 0, 'roundingamount' => 0,
            'item_id' => [$this->item['gold'], $this->item['gold']], 'productdesc' => ['Chain', 'Bangle'], 'productpurity' => [0.92, 0.92], 'productqty' => [1, 1],
            'productgweight' => [100, 10], 'productpweight' => [92, 9.2], 'productunitmaking' => [999, 7], 'producttotalmaking' => [$making, 70],
            'productstoneweight' => [5, 0], 'productstonerate' => [50, 0], 'productstonevalue' => [999, 0],
            'productsubtotal' => [20000, 2000], 'productvat' => [0, 0], 'producttotal' => [20000, 2000], 'productbarcodeable' => [2, 2],
        ])->assertRedirect();
        $this->assertNotNull(DB::table('tbl_bill')->where('id', $billId)->first(), 'the Classic post saved no bill');

        return $billId;
    }

    /** Post /createinvoice: one non-barcode line of 100 g (purity 1) with 5 g of stones at 50 / g, making 500. */
    private function postInvoice(int $party, float $subtotal): void
    {
        $this->post('/createinvoice?branch='.$this->branch, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->branch, 'exchangeratecreateinvoice' => 1,
            'invoicetype' => HedgeFixing::FIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => self::OUNCE,
            'metalgrate' => InvoiceMath::ounceRateToGramRate(self::OUNCE, 3.6725), 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'productdetailsid' => [0], 'item_id' => [$this->item['plain']], 'productdesc' => ['SID line'], 'productpurity' => [1], 'productqty' => [1],
            'productgweight' => [100], 'productpweight' => [100], 'productunitmaking' => [0], 'producttotalmaking' => [0],
            'productsubtotal' => [$subtotal], 'productvat' => [0], 'producttotal' => [$subtotal], 'productbarcodeable' => [2],
            'productstoneweight' => [5], 'productstonerate' => [50], 'productstonevalue' => [999],
        ])->assertRedirect();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }
}
