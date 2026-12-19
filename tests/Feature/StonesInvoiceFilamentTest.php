<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\KaratPricing;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\MetalRates;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones on sales invoices in the panel (App\Support\Stones): Stone Wt / Stone Rate / Stone Value on the lines of
 * Create Invoice, Create Invoice Wholesale and Edit Invoice, the gold valued on the net weight, the stones apart from
 * the making and untaxed, a barcode's stones filled when it is picked, the non-barcode stone stock moved
 * (App\Support\StoneStock), a hedged invoice's fixing on the metal value only, and the view's stone columns.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesInvoiceFilamentTest.php
 */
class StonesInvoiceFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private const METAL_EXCHANGE_RATE = 3.674;

    private User $admin;

    private int $branch;

    /** @var array<string, int> gold (non-barcode), piece (barcodeable), karat18 (non-barcode, karat 18) */
    private array $item = [];

    /** A barcode of 100 g with 5 g of stones that cost 200 (40 / g). */
    private int $barcode;

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        // one branch of Gold only: the create pages open straight on the form
        $this->branch = (int) DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->value('id');
        DB::table('tbl_branch_metal_type')->where('branch_id', $this->branch)->delete();
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => (int) DB::table('tbl_invoice')->max('id') + 1]);

        $code = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1, 'metal_type_id' => Metal::GOLD] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'SIF-GOLD-'.uniqid(), 'description' => 'SIF gold', 'barcodeable' => 2] + $line),
            'piece' => $this->row('tbl_item', ['karat' => '', 'item_code' => 'SIF-PIECE-'.uniqid(), 'description' => 'SIF piece', 'barcodeable' => 1] + $line),
            'karat18' => $this->row('tbl_item', ['karat' => '18', 'item_code' => 'SIF-K18-'.uniqid(), 'description' => 'SIF 18K', 'barcodeable' => 2, 'standard_purity' => 0.75, 'actual_purity' => 0.75] + $line),
        ];
        $this->barcode = $this->row('tbl_item_barcode', ['item_id' => $this->item['piece'], 'barcode' => 'SIFB-'.uniqid(),
            'description' => 'SIF ring with stones', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 87.4, 'stone_weight' => 5, 'stone_value' => 200,
            'branch' => $this->branch, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        // the non-barcode stock: 20 g of stones that cost 800 (40 / g)
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->item['gold'])->delete();
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['gold'], 'branch' => $this->branch, 'rem_qty' => 10, 'rem_gweight' => 1000, 'rem_pweight' => 920,
            'rem_stone_weight' => 20, 'rem_stone_value' => 800]);

        $this->party = $this->row('tbl_party', ['party_name' => 'SIF Customer '.uniqid(), 'type' => 1, 'contact_number' => 'SIF-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'SIF Salesman', 'branch' => $this->branch, 'active' => 1]);

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        $this->refreshCaches();
        VoidRegister::setReason(null);
        // MetalRates keeps the karat rates of the request: forget the ones this test set
        (fn () => self::$cache = null)->bindTo(null, MetalRates::class)();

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

    public function test_a_retail_fix_invoice_with_stones_values_the_gold_on_the_net_weight_and_keeps_the_stones_untaxed(): void
    {
        // 100 g with 5 g of stones at 50 / g sold for 20,000: the gold is 95 g × 0.92 = 87.4 pure g
        $component = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateInvoice::class)
            ->set('data.party', $this->party)->set('data.salesman', $this->salesman)
            ->set('data.metalozrate', self::OUNCE)->set('data.metalexchangerate', self::METAL_EXCHANGE_RATE)
            ->set('data.invoicetype', HedgeFixing::FIX)->set('data.invoicehedgetype', HedgeFixing::WITHOUT)->set('data.invoicetax', 1)
            ->set('data.items', ['a' => $this->line('gold', 20000)])->set('data.payments', [])
            ->set('data.items.a.stone_weight', '5')
            ->set('data.items.a.stone_rate', '50');

        $metal = InvoiceMath::retailMetalValue(87.4, self::OUNCE, 1);
        $making = round(20000 - $metal - 250, 2);
        $component->assertSet('data.items.a.stone_value', '250.00')
            ->assertSet('data.items.a.pweight', '87.400')
            ->assertSet('data.items.a.totalmaking', InvoiceMath::fmtAmount($making))
            ->assertSet('data.items.a.vat', InvoiceMath::fmtAmount((20000 - 250) * 0.05))
            ->assertSee('Stone weight');

        // more stones than the gross weight are refused on the line
        $component->set('data.items.a.stone_weight', '101')->call('create')->assertHasErrors(['data.items.a.stone_weight']);
        $component->set('data.items.a.stone_weight', '5')->set('data.items.a.stone_rate', '50')->call('create')->assertHasNoErrors();

        $invoice = DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
        $detail = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->first();
        $this->assertEqualsWithDelta(100, (float) $detail->gweight, 0.0005);
        $this->assertEqualsWithDelta(87.4, (float) $detail->pweight, 0.0005);
        $this->assertEqualsWithDelta(5, (float) $detail->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $detail->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $detail->stone_value, 0.005);
        $this->assertEqualsWithDelta($making, (float) $detail->totalmaking, 0.005);
        $this->assertEqualsWithDelta(987.5, (float) $detail->vat, 0.005);

        $this->assertEqualsWithDelta(5, (float) $invoice->totalstoneweight, 0.0005);
        $this->assertEqualsWithDelta(250, (float) $invoice->totalstonevalue, 0.005);
        $this->assertEqualsWithDelta(87.4, (float) $invoice->totalpweight, 0.0005);
        $this->assertEqualsWithDelta(987.5, (float) $invoice->vat, 0.005);
        // the header total making: the making with its VAT, plus the stones (App\Support\MakingVat)
        $this->assertEqualsWithDelta($making, (float) $invoice->subtotalmaking, 0.005);
        $this->assertEqualsWithDelta($making * 1.05 + 250, (float) $invoice->totalmaking, 0.01);

        // the view shows the stones only on an invoice that has some
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertSee('Stone Wt')->assertSee('Total Stone Value');
        $plain = InvoiceSaver::create($this->data(['a' => $this->line('gold', 20000)]), InvoiceMath::RETAIL);
        Livewire::test(ViewInvoice::class, ['record' => $plain])->assertDontSee('Stone Wt')->assertDontSee('Total Stone Value');
    }

    public function test_a_wholesale_line_adds_its_stones_to_the_subtotal_without_vat(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateInvoiceWholesale::class)
            ->set('data.party', $this->party)->set('data.salesman', $this->salesman)
            ->set('data.metalozrate', self::OUNCE)->set('data.metalexchangerate', self::METAL_EXCHANGE_RATE)
            ->set('data.invoicetype', HedgeFixing::FIX)->set('data.invoicehedgetype', HedgeFixing::WITHOUT)->set('data.invoicetax', 1)
            ->set('data.items', ['a' => ['unitmaking' => '10.00', 'quantity' => 0] + $this->line('gold', 0)])
            ->set('data.items.a.stone_weight', '5')
            ->set('data.items.a.stone_rate', '50');

        // making 10 / g on the NET 95 g = 950 (WinGold's Making Rate × Net Weight); the gold on 87.4 pure g; the
        // stones 250, no VAT on them
        $metal = InvoiceMath::wholesaleMetalValue(87.4, self::OUNCE, self::METAL_EXCHANGE_RATE);
        $component->assertSet('data.items.a.pweight', '87.400')
            ->assertSet('data.items.a.totalmaking', '950.00')
            ->assertSet('data.items.a.stone_value', '250.00')
            ->assertSet('data.items.a.subtotal', InvoiceMath::fmtAmount(950 + $metal + 250))
            ->assertSet('data.items.a.vat', '47.50');

        $component->call('create')->assertHasNoErrors();
        $invoice = DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
        $this->assertEqualsWithDelta(250, (float) DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->value('stone_value'), 0.005);
        $this->assertEqualsWithDelta(250, (float) $invoice->totalstonevalue, 0.005);
        $this->assertEqualsWithDelta(950 + $metal + 250, (float) $invoice->subtotal, 0.01);
    }

    public function test_picking_a_barcode_fills_its_stones_at_their_cost_rate(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateInvoice::class);
        $key = array_key_first($component->get('data.items'));

        $component->set('data.items.'.$key.'.pid', ItemPicker::encode(ItemPicker::BARCODE, $this->barcode))
            ->assertSet('data.items.'.$key.'.stone_weight', '5.000')
            ->assertSet('data.items.'.$key.'.stone_rate', '40')
            ->assertSet('data.items.'.$key.'.stone_value', '200.00')
            ->assertSet('data.items.'.$key.'.pweight', '87.400');

        // the selling rate may differ from the cost
        $component->set('data.items.'.$key.'.stone_rate', '60')->assertSet('data.items.'.$key.'.stone_value', '300.00');

        // ?barcode= fills the first line the same way
        $preset = Livewire::withQueryParams(['branch' => $this->branch, 'barcode' => $this->barcode])->test(CreateInvoice::class);
        $line = collect($preset->get('data.items'))->first();
        $this->assertSame('5.000', $line['stone_weight']);
        $this->assertSame('40', $line['stone_rate']);
    }

    public function test_a_non_barcode_line_takes_its_stones_out_of_stock_and_an_edit_or_delete_puts_them_back(): void
    {
        $id = InvoiceSaver::create($this->data(['a' => ['stone_weight' => '5', 'stone_rate' => '50'] + $this->line('gold', 20000)]), InvoiceMath::RETAIL);
        // out at the average cost of the stock (40 / g), not at the selling rate
        $this->assertStock(15, 600);

        $edit = Livewire::test(EditInvoice::class, ['record' => $id]);
        $key = array_key_first($edit->get('data.items'));
        $edit->assertSet('data.items.'.$key.'.stone_weight', '5.000')
            ->assertSet('data.items.'.$key.'.stone_value', '250.00')
            ->set('data.items.'.$key.'.stone_weight', '2')
            ->call('save')->assertHasNoErrors();
        // the 5 g came back, 2 g went out again
        $this->assertStock(18, 720);
        $this->assertEqualsWithDelta(2, (float) DB::table('tbl_invoice')->where('id', $id)->value('totalstoneweight'), 0.0005);
        $this->assertEqualsWithDelta(100, (float) DB::table('tbl_invoice')->where('id', $id)->value('totalstonevalue'), 0.005);

        // a void (or delete: the same reversal, LegacyDeleter::reverseInvoiceStock()) puts the 2 g back
        VoidRegister::setReason('Stones test');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::INVOICE, $id, (int) $this->admin->userid);
        $this->assertStock(20, 800);
    }

    public function test_a_hedged_invoice_fixes_the_metal_value_only(): void
    {
        $id = InvoiceSaver::create($this->data(['a' => ['stone_weight' => '5', 'stone_rate' => '50'] + $this->line('gold', 20000)], [
            'invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::HEDGE, 'invoicetax' => 1,
        ]), InvoiceMath::RETAIL);

        $metal = InvoiceMath::retailMetalValue(87.4, self::OUNCE, 1);
        $making = 20000 - $metal - 250;
        $invoice = DB::table('tbl_invoice')->where('id', $id)->first();
        // VAT on the making only; the party pays the making, its VAT and the stones in money
        $this->assertEqualsWithDelta($making * 0.05, (float) $invoice->vat, 0.01);
        $this->assertEqualsWithDelta($making * 1.05 + 250, (float) $invoice->totalmaking, 0.01);

        $fixing = DB::table('tbl_fix_metal')->where('invoice_id', $id)->first();
        $this->assertNotNull($fixing);
        $this->assertEqualsWithDelta($metal, (float) $fixing->amount, 0.01);
        $this->assertEqualsWithDelta(87.4, (float) $fixing->pweight, 0.0005);
    }

    public function test_a_karat_rate_prices_the_net_grams_of_a_line_with_stones(): void
    {
        MetalRates::set('18', 380.00);
        $line = ['item_id' => $this->item['karat18'], 'karat' => '18', 'gweight' => '100.000'];

        $this->assertEqualsWithDelta(38000, KaratPricing::metalValue($line, self::OUNCE), 0.001);
        $this->assertEqualsWithDelta(95 * 380, KaratPricing::metalValue(['stone_weight' => '5'] + $line, self::OUNCE), 0.001);
    }

    // ------------------------------------------------------------------ helpers

    private function assertStock(float $weight, float $value): void
    {
        $row = DB::table('tbl_item_nonbarcode')->where('item_id', $this->item['gold'])->where('branch', $this->branch)->first();
        $this->assertEqualsWithDelta($weight, (float) $row->rem_stone_weight, 0.0005, 'stone grams in stock');
        $this->assertEqualsWithDelta($value, (float) $row->rem_stone_value, 0.005, 'stone cost in stock');
    }

    /** A non-barcode line of 100 g at 0.92 (no stones) sold for $subtotal. */
    private function line(string $item, float $subtotal): array
    {
        return [
            'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item[$item]),
            'item_id' => $this->item[$item], 'item_details_id' => $this->item[$item], 'barcodeable' => 2,
            'taxable' => 1, 'karat' => '', 'description' => 'SIF '.$item, 'purity' => '0.920', 'quantity' => 1, 'gweight' => '100.000', 'pweight' => '92.000',
            'unitmaking' => '0.00', 'totalmaking' => '0.00', 'subtotal' => number_format($subtotal, 2, '.', ''), 'vat' => '0.00', 'total' => number_format($subtotal, 2, '.', ''),
        ];
    }

    /** The panel's form state for InvoiceSaver after InvoiceMath::recompute() (Fix, W/O Hedge, taxed unless $extra says). */
    private function data(array $items, array $extra = []): array
    {
        return InvoiceMath::recompute($extra + [
            'branch' => $this->branch, 'party' => $this->party, 'date' => date('Y-m-d'), 'salesman' => $this->salesman, 'currency' => 1, 'exchangerate' => 1,
            'invoicetype' => HedgeFixing::FIX, 'invoicehedgetype' => HedgeFixing::WITHOUT, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicerefnumber' => 'SIF-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalexchangerate' => self::METAL_EXCHANGE_RATE, 'karatrates' => true, 'roundingamount' => 0, 'credit' => 0,
            'payments' => [], 'items' => $items,
        ], InvoiceMath::RETAIL);
    }
}
