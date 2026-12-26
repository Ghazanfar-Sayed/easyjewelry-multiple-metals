<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemDetailsAction;
use App\Filament\Support\ItemPicker;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The panel's "Item Details" pop-up of bill and invoice lines (App\Filament\Support\ItemDetailsAction), like WinGold's:
 * it shows the line, recomputes it through the line's own maths as the user types (stones off the gross weight, the
 * making per GROSS gram, VAT never on the stones), writes it back on Save (Close leaves the line as it was), moves to the
 * next line, and opens by itself when an item is entered (bills: any; invoices: a non-barcode item, never a barcode).
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesItemDetailsFilamentTest.php
 */
class StonesItemDetailsFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private const METAL_EXCHANGE_RATE = 3.674;

    private const MODAL = 'mountedActions.0.data.';

    private User $admin;

    private int $branch;

    /** @var array<string, int> gold (non-barcode), piece (barcodeable) */
    private array $item = [];

    /** A barcode of 100 g with 5 g of stones that cost 200 (40 / g). */
    private int $barcode;

    private int $supplier;

    private int $customer;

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
        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1, 'karat' => '', 'metal_type_id' => Metal::GOLD] + ($code ? ['vat_code_id' => $code] : []);
        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'SID-GOLD-'.uniqid(), 'description' => 'SID gold', 'barcodeable' => 2] + $line),
            'piece' => $this->row('tbl_item', ['item_code' => 'SID-PIECE-'.uniqid(), 'description' => 'SID piece', 'barcodeable' => 1] + $line),
        ];
        $this->barcode = $this->row('tbl_item_barcode', ['item_id' => $this->item['piece'], 'barcode' => 'SIDB-'.uniqid(),
            'description' => 'SID ring with stones', 'purity' => 0.92, 'gweight' => 100, 'pweight' => 87.4, 'stone_weight' => 5, 'stone_value' => 200,
            'branch' => $this->branch, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0]);
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->item['gold'])->delete();
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['gold'], 'branch' => $this->branch, 'rem_qty' => 10, 'rem_gweight' => 1000, 'rem_pweight' => 920,
            'rem_stone_weight' => 20, 'rem_stone_value' => 800]);

        $this->supplier = $this->row('tbl_party', ['party_name' => 'SID Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'SIDS-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'SID Customer '.uniqid(), 'type' => 1, 'contact_number' => 'SIDC-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'SID Salesman', 'branch' => $this->branch, 'active' => 1]);

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        $this->refreshCaches();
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

    public function test_a_bill_line_is_edited_in_the_item_details_pop_up_and_saved_with_its_stones(): void
    {
        // 100 g at 0.92 bought for 20,000, no stones yet
        $component = $this->bill(CreateBill::class)->set('data.details', ['a' => $this->billLine(20000)]);

        $component->mountAction($this->itemDetails('details', 'a'))
            ->assertSet(self::MODAL.'gweight', 100)
            ->assertSet(self::MODAL.'description', 'SID line')
            ->assertSet(self::MODAL.'net_weight', '100.000')
            // WinGold's rows: making, stones, metal, totals; a retail line's making is worked out, its amounts typed
            ->assertFormFieldExists('unitmaking', fn (TextInput $field): bool => $field->getLabel() === 'Making Rate' && $field->isReadOnly())
            ->assertFormFieldExists('making_vat', fn (TextInput $field): bool => $field->getLabel() === 'Tax @ 5 %')
            ->assertFormFieldExists('stone_vat', fn (TextInput $field): bool => $field->getLabel() === 'Tax on stones' && $field->isReadOnly())
            ->assertFormFieldExists('metal_value')
            ->assertFormFieldExists('subtotal', fn (TextInput $field): bool => $field->getLabel() === 'Total Amount' && ! $field->isReadOnly())
            ->assertFormFieldExists('total', fn (TextInput $field): bool => $field->getLabel() === 'Net Amount' && ! $field->isReadOnly());
        // the pop-up renders its four column titles and the WinGold status line (line no | item | description | …)
        $html = $component->instance()->getSchema('mountedActionSchema0')->toHtml();
        foreach (['Weight / Quantity', 'Rate', 'Amount', 'Tax', 'Gross Weight', 'Stone Rate', 'Metal Rate', 'Total Tax', 'No VAT on stones'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('1  |  SID-GOLD-', $html);
        $this->assertStringContainsString('|  SID line  |  0.920  |  100.000 g  |  ', $html);

        // 5 g of stones at 50 / g: the gold is 95 g × 0.92 = 87.4 pure g, the stones 250 apart and untaxed
        $component->set(self::MODAL.'stone_weight', 5)->set(self::MODAL.'stone_rate', 50);
        $metal = BillMath::metalValue(87.4, self::OUNCE, 1, true);
        $making = round(20000 - $metal - 250, 2);
        $component->assertSet(self::MODAL.'stone_value', 250.0)
            ->assertSet(self::MODAL.'net_weight', '95.000')
            ->assertSet(self::MODAL.'pweight', 87.4)
            ->assertSet(self::MODAL.'totalmaking', $making)
            // the making per gram of the GROSS weight, stones included
            ->assertSet(self::MODAL.'unitmaking', round($making / 100, 2))
            ->assertSet(self::MODAL.'vat', round((20000 - 250) * 0.05, 2))
            ->assertSet(self::MODAL.'making_vat', InvoiceMath::fmtAmount($making * 0.05))
            ->assertSet(self::MODAL.'stone_vat', '0.00')
            ->assertSet(self::MODAL.'metal_value', InvoiceMath::fmtAmount(20000 - $making - 250))
            // the line is untouched until Save
            ->assertSet('data.details.a.stone_weight', null);

        $component->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame([], $component->get('mountedActions'));
        $component->assertSet('data.details.a.stone_weight', 5)
            ->assertSet('data.details.a.stone_rate', 50)
            ->assertSet('data.details.a.stone_value', 250.0)
            ->assertSet('data.details.a.pweight', 87.4)
            ->assertSet('data.details.a.totalmaking', $making)
            ->assertSet('data.details.a.unitmaking', round($making / 100, 2))
            ->assertSet('data.details.a.vat', round((20000 - 250) * 0.05, 2))
            // the totals follow the line; Stone Wt shows its net weight and stone value
            ->assertSee('Total Stone Value')->assertSee('Net Wt 95.000 g · Stones 250.00');

        $component->call('create')->assertHasNoErrors();
        $detail = DB::table('tbl_bill_details')->where('bill_id', DB::table('tbl_bill')->where('party', $this->supplier)->max('id'))->first();
        $this->assertEqualsWithDelta(5, (float) $detail->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $detail->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $detail->stone_value, 0.005);
        $this->assertEqualsWithDelta(87.4, (float) $detail->pweight, 0.0005);
        $this->assertEqualsWithDelta($making, (float) $detail->totalmaking, 0.005);
    }

    public function test_a_wholesale_bill_line_takes_its_making_rate_per_gross_gram_in_the_pop_up(): void
    {
        $component = $this->bill(CreateBillWholesale::class)
            ->set('data.details', ['a' => ['unitmaking' => 0, 'totalmaking' => 0] + $this->billLine(0)]);

        $component->mountAction($this->itemDetails('details', 'a'))
            ->set(self::MODAL.'stone_weight', 5)
            ->set(self::MODAL.'stone_rate', 50)
            ->set(self::MODAL.'unitmaking', 10)
            // 10 / g on the GROSS 100 g: the stones do not lower the making, however heavy (user, 2026-12-21)
            ->assertSet(self::MODAL.'totalmaking', 1000.0)
            ->set(self::MODAL.'stone_weight', 50)
            ->assertSet(self::MODAL.'totalmaking', 1000.0)
            ->set(self::MODAL.'stone_weight', 5)
            ->set(self::MODAL.'gweight', 105)
            ->assertSet(self::MODAL.'totalmaking', 1050.0)
            ->set(self::MODAL.'totalmaking', 1575)
            ->assertSet(self::MODAL.'unitmaking', 15.0)
            ->callMountedAction()->assertHasNoActionErrors();

        $component->assertSet('data.details.a.gweight', 105)
            ->assertSet('data.details.a.totalmaking', 1575.0)
            ->assertSet('data.details.a.unitmaking', 15.0)
            ->assertSet('data.details.a.stone_value', 250.0)
            ->assertSet('data.details.a.pweight', round(100 * 0.92, 3));
    }

    public function test_closing_the_pop_up_leaves_the_line_as_it_was(): void
    {
        $component = $this->bill(CreateBill::class)->set('data.details', ['a' => $this->billLine(20000)]);
        $before = $component->get('data.details.a');

        $component->mountAction($this->itemDetails('details', 'a'))
            ->set(self::MODAL.'stone_weight', 5)->set(self::MODAL.'stone_rate', 50)->set(self::MODAL.'subtotal', 30000)
            ->call('unmountAction');

        $this->assertSame([], $component->get('mountedActions'));
        $this->assertEquals($before, $component->get('data.details.a'));
    }

    public function test_the_pop_up_shows_every_figure_with_the_same_decimals_and_changes_none_of_them(): void
    {
        $line = ['purity' => 0.9167, 'stone_weight' => 5, 'stone_rate' => 12.345, 'gweight' => 100] + $this->billLine(20000);
        $component = $this->bill(CreateBill::class)->set('data.details', ['a' => $line]);

        $component->mountAction($this->itemDetails('details', 'a'));
        foreach (['gweight' => '100.000', 'stone_weight' => '5.000', 'subtotal' => '20000.00', 'quantity' => '1',
            // more decimals than the box has: shown as typed, never rounded
            'purity' => 0.9167, 'stone_rate' => 12.345] as $field => $shown) {
            $this->assertSame($shown, $component->get(self::MODAL.$field), $field);
        }

        // a figure typed gets its decimals, a box emptied stays empty
        $component->set(self::MODAL.'gweight', '88');
        $this->assertSame('88.000', $component->get(self::MODAL.'gweight'));
        $component->set(self::MODAL.'gweight', '');
        $this->assertNull($component->get(self::MODAL.'gweight'));
        $component->callMountedAction()->assertHasActionErrors(['gweight' => 'required']);

        $component->set(self::MODAL.'gweight', '88')->callMountedAction()->assertHasNoActionErrors();
        foreach (['gweight' => 88.0, 'purity' => 0.9167, 'stone_rate' => 12.345, 'subtotal' => 20000.0] as $field => $saved) {
            $this->assertEqualsWithDelta($saved, (float) $component->get('data.details.a.'.$field), 1e-9, $field);
        }
    }

    public function test_next_saves_the_line_and_opens_the_one_after_it(): void
    {
        $component = $this->bill(CreateBill::class)->set('data.details', ['a' => $this->billLine(20000), 'b' => $this->billLine(10000)]);

        $component->mountAction($this->itemDetails('details', 'a'))
            ->set(self::MODAL.'stone_weight', 2)->set(self::MODAL.'stone_rate', 100)
            ->callMountedAction(['go' => 'next']);

        $component->assertSet('data.details.a.stone_value', 200.0)
            ->assertSet('mountedActions.0.name', ItemDetailsAction::NAME)
            ->assertSet('mountedActions.0.arguments.item', 'b')
            ->assertSet(self::MODAL.'subtotal', 10000);
    }

    public function test_entering_an_item_on_a_bill_line_opens_the_pop_up(): void
    {
        $component = $this->bill(CreateBill::class);
        $key = array_key_first($component->get('data.details'));

        $component->set('data.details.'.$key.'.item_id', $this->item['gold'])
            ->assertSet('mountedActions.0.name', ItemDetailsAction::NAME)
            ->assertSet('mountedActions.0.arguments.item', $key)
            ->assertSet(self::MODAL.'description', 'SID gold');
    }

    public function test_an_invoice_line_is_edited_in_the_pop_up_and_the_invoice_saves_its_stones(): void
    {
        $component = $this->invoice(CreateInvoice::class)->set('data.items', ['a' => $this->invoiceLine(20000)]);

        $component->mountAction($this->itemDetails('items', 'a'))
            ->assertSet(self::MODAL.'gweight', '100.000')
            ->set(self::MODAL.'stone_weight', '5')
            ->set(self::MODAL.'stone_rate', '50');

        $metal = InvoiceMath::retailMetalValue(87.4, self::OUNCE, 1);
        $making = round(20000 - $metal - 250, 2);
        $component->assertSet(self::MODAL.'stone_value', '250.00')
            ->assertSet(self::MODAL.'pweight', '87.400')
            ->assertSet(self::MODAL.'totalmaking', InvoiceMath::fmtAmount($making))
            ->assertSet(self::MODAL.'unitmaking', InvoiceMath::fmtAmount($making / 100))
            ->assertSet(self::MODAL.'vat', InvoiceMath::fmtAmount((20000 - 250) * 0.05));

        // the total typed: the subtotal is solved from it (the stones untaxed)
        $component->set(self::MODAL.'total', '21000')
            ->assertSet(self::MODAL.'subtotal', InvoiceMath::fmtAmount((21000 + 0.05 * 250) / 1.05))
            ->callMountedAction()->assertHasNoActionErrors();

        $subtotal = round((21000 + 0.05 * 250) / 1.05, 2);
        $component->assertSet('data.items.a.stone_weight', '5.000')
            ->assertSet('data.items.a.stone_rate', '50')
            ->assertSet('data.items.a.stone_value', '250.00')
            ->assertSet('data.items.a.subtotal', InvoiceMath::fmtAmount($subtotal))
            ->assertSet('data.items.a.vat', InvoiceMath::fmtAmount(($subtotal - 250) * 0.05))
            ->assertSee('Net 95.000 g · Stones 250.00');

        $component->call('create')->assertHasNoErrors();
        $invoice = DB::table('tbl_invoice')->where('party', $this->customer)->orderByDesc('id')->first();
        $detail = DB::table('tbl_invoice_details')->where('invoice_id', $invoice->id)->first();
        $this->assertEqualsWithDelta(5, (float) $detail->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $detail->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $detail->stone_value, 0.005);
        $this->assertEqualsWithDelta($subtotal, (float) $detail->subtotal, 0.005);
        $this->assertEqualsWithDelta(250, (float) $invoice->totalstonevalue, 0.005);
    }

    public function test_a_wholesale_invoice_line_takes_its_making_per_gross_gram(): void
    {
        $component = $this->invoice(CreateInvoiceWholesale::class)
            ->set('data.items', ['a' => ['unitmaking' => '0.00', 'quantity' => 0] + $this->invoiceLine(0)]);

        $component->mountAction($this->itemDetails('items', 'a'))
            ->set(self::MODAL.'stone_weight', '5')
            ->set(self::MODAL.'stone_rate', '50')
            ->set(self::MODAL.'unitmaking', '10')
            ->assertSet(self::MODAL.'totalmaking', '1000.00')
            ->assertSet(self::MODAL.'making_vat', '50.00')
            ->assertSet(self::MODAL.'vat', '50.00');
        // the making is typed in the base currency; the wholesale invoice has no quantity per line
        $html = $component->instance()->getSchema('mountedActionSchema0')->toHtml();
        $this->assertStringContainsString('Tax @ 5 %', $html);
        $this->assertStringNotContainsString('No of Pieces', $html);
        $component->callMountedAction()->assertHasNoActionErrors();

        $metal = InvoiceMath::wholesaleMetalValue(87.4, self::OUNCE, self::METAL_EXCHANGE_RATE);
        $component->assertSet('data.items.a.totalmaking', '1000.00')
            ->assertSet('data.items.a.unitmaking', '10.00')
            ->assertSet('data.items.a.subtotal', InvoiceMath::fmtAmount(1000 + $metal + 250));
    }

    public function test_a_non_barcode_pick_opens_the_pop_up_and_a_barcode_pick_does_not(): void
    {
        $component = $this->invoice(CreateInvoice::class);
        $key = array_key_first($component->get('data.items'));

        $component->set('data.items.'.$key.'.pid', ItemPicker::encode(ItemPicker::BARCODE, $this->barcode));
        $this->assertSame([], $component->get('mountedActions'));
        $component->assertSet('data.items.'.$key.'.stone_value', '200.00');

        $component->set('data.items', ['n' => []])
            ->set('data.items.n.pid', ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['gold']))
            ->assertSet('mountedActions.0.name', ItemDetailsAction::NAME)
            ->assertSet('mountedActions.0.arguments.item', 'n');

        // a barcode line's weights and stones are the piece's: read-only in the pop-up too
        $component->call('unmountAction')
            ->set('data.items', ['a' => $this->invoiceLine(20000), 'b' => []])
            ->set('data.items.b.pid', ItemPicker::encode(ItemPicker::BARCODE, $this->barcode))
            ->mountAction($this->itemDetails('items', 'b'))
            ->assertSet(self::MODAL.'stone_weight', '5.000')
            ->assertFormFieldIsReadOnly('gweight')
            ->assertFormFieldIsReadOnly('stone_weight')
            ->assertFormFieldExists('stone_rate', fn (TextInput $field): bool => ! $field->isReadOnly())
            ->assertFormFieldExists('total', fn (TextInput $field): bool => ! $field->isReadOnly());
    }

    // ------------------------------------------------------------------ helpers

    private function itemDetails(string $repeater, string $key): TestAction
    {
        return TestAction::make(ItemDetailsAction::NAME)->schemaComponent($repeater)->arguments(['item' => $key]);
    }

    /** @param  class-string  $page */
    private function bill(string $page): Testable
    {
        return Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test($page)
            ->set('data.party', $this->supplier)->set('data.billtype', HedgeFixing::FIX)->set('data.billhedgetype', HedgeFixing::WITHOUT)->set('data.billtax', 1)
            ->set('data.billrefnumber', 'SID-'.uniqid())->set('data.karatrates', false)->set('data.metalozrate', self::OUNCE)->set('data.payments', []);
    }

    /** @param  class-string  $page */
    private function invoice(string $page): Testable
    {
        return Livewire::withQueryParams(['branch' => $this->branch])->test($page)
            ->set('data.party', $this->customer)->set('data.salesman', $this->salesman)
            ->set('data.metalozrate', self::OUNCE)->set('data.metalexchangerate', self::METAL_EXCHANGE_RATE)
            ->set('data.invoicetype', HedgeFixing::FIX)->set('data.invoicehedgetype', HedgeFixing::WITHOUT)->set('data.invoicetax', 1)
            ->set('data.payments', []);
    }

    /** @return array<string, mixed> a bill line of the form state: 100 g at 0.92 of the non-barcode item */
    private function billLine(float $subtotal): array
    {
        return [
            'item_id' => $this->item['gold'], 'description' => 'SID line', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 100,
            'taxable' => 1, 'karat' => '', 'subtotal' => $subtotal, 'totalmaking' => 0, 'barcodeable' => 2,
            'indetailsid' => null, 'tid' => 0, 'pieces' => [],
        ];
    }

    /** @return array<string, mixed> an invoice line of 100 g at 0.92 of the non-barcode item (no stones) sold for $subtotal */
    private function invoiceLine(float $subtotal): array
    {
        return [
            'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item['gold']),
            'item_id' => $this->item['gold'], 'item_details_id' => $this->item['gold'], 'barcodeable' => 2,
            'taxable' => 1, 'karat' => '', 'description' => 'SID gold', 'purity' => '0.920', 'quantity' => 1, 'gweight' => '100.000', 'pweight' => '92.000',
            'stone_weight' => '0.000', 'stone_rate' => '0',
            'unitmaking' => '0.00', 'totalmaking' => '0.00', 'subtotal' => number_format($subtotal, 2, '.', ''), 'vat' => '0.00', 'total' => number_format($subtotal, 2, '.', ''),
        ];
    }
}
