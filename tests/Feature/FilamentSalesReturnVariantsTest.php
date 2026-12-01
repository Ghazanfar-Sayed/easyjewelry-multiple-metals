<?php

namespace Tests\Feature;

use App\Filament\Resources\SalesReturns\InvoicedItemPicker;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The two classic sales-return variants as modes of the panel's Enter Sales Return page
 * (/admin/sales-returns/create):
 *
 *  - /entersalesreturn1?party= ("Select Item" of the party's invoiced items) = "Add from invoiced items";
 *  - /entersalesreturn2 (Unit / Total Making typed, subtotal worked out) = the "Enter making" switch.
 *
 * Each saves exactly the rows the classic page saves for the same input (header, lines, barcodes,
 * non-barcode stock). The panel save runs inside a savepoint that is rolled back before the classic post,
 * so both start from the same database. Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentSalesReturnVariantsTest.php
 */
class FilamentSalesReturnVariantsTest extends TestCase
{
    use InsertsLegacyRows;

    private const RATE = 2000;

    private User $admin;

    private int $home;

    private int $party;

    private int $ring;   // barcodeable, taxable

    private int $chain;  // non-barcodeable, taxable

    private int $invoice;

    private int $invoiceLine;

    private int $soldBarcode;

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
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->ring = $this->row('tbl_item', ['karat' => '', 'item_code' => 'SRV'.uniqid(), 'description' => 'SRV ring', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 1, 'taxable' => 1]);
        $this->chain = $this->row('tbl_item', ['karat' => '', 'item_code' => 'SRV'.uniqid(), 'description' => 'SRV chain', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'SRV '.uniqid(), 'type' => 1, 'contact_number' => 'SRV-'.uniqid(),
            'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
        $other = $this->row('tbl_party', ['party_name' => 'SRV other '.uniqid(), 'type' => 1, 'contact_number' => 'SRV-'.uniqid(),
            'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);

        // the ring was sold to the party as barcode $soldBarcode; the chain on the same invoice; another party bought a ring too
        $this->soldBarcode = $this->row('tbl_item_barcode', ['in_type' => 1, 'item_id' => $this->ring, 'barcode' => 'SRV'.uniqid(), 'description' => 'SRV ring',
            'purity' => 0.916, 'gweight' => 10.5, 'gweighttag' => 10.5, 'pweight' => 9.618, 'branch' => $this->home, 'available' => 1]);
        $this->invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2026-11-20', 'party' => $this->party,
            'currency' => 1, 'exchangerate' => 1, 'total' => 3150, 'branch' => $this->home]);
        $this->invoiceLine = $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'item_id' => $this->ring, 'item_details_id' => $this->soldBarcode,
            'description' => 'SRV ring', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 10.5, 'pweight' => 9.618, 'subtotal' => 3000, 'vat' => 150, 'total' => 3150, 'branch' => $this->home]);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'item_id' => $this->chain, 'item_details_id' => $this->chain,
            'description' => 'SRV chain', 'purity' => 0.916, 'quantity' => 5, 'gweight' => 50, 'pweight' => 45.8, 'total' => 9000, 'branch' => $this->home]);
        $otherInvoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2026-11-21', 'party' => $other,
            'currency' => 1, 'exchangerate' => 1, 'total' => 100, 'branch' => $this->home]);
        $this->row('tbl_invoice_details', ['invoice_id' => $otherInvoice, 'item_id' => $this->ring, 'item_details_id' => $this->soldBarcode + 100000,
            'description' => 'SRV ring', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 7, 'pweight' => 6.412, 'total' => 100, 'branch' => $this->home]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_add_from_invoiced_items_fills_the_lines_as_the_classic_select_item_list_does(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->home, 'party' => $this->party])->test(CreateSalesReturn::class)
            ->assertSet('data.party', $this->party);   // ?party= of a /entersalesreturn1 link
        $page->set('data.metalozrate', self::RATE)->set('data.exchangerate', 1);

        // only the party's barcodeable invoiced lines at the branch are offered
        $this->assertSame([$this->invoiceLine], array_keys(InvoicedItemPicker::options($this->party, $this->home)),
            'only the party\'s barcodeable invoiced lines at the branch are offered');
        $page->callAction($this->pickAction(), ['lines' => [$this->invoiceLine]])->assertHasNoActionErrors();

        $details = array_values($page->instance()->data['details']);
        $this->assertCount(1, $details, 'the empty opening line made way for the picked one');
        $line = $details[0];
        $pweight = round(10.5 * 0.916, 3);
        $subtotal = round($pweight / (float) cfg('grams_per_ounce_rate') * self::RATE, 2);
        $vat = round($subtotal * 0.05, 2);

        $this->assertSame($this->ring, (int) $line['item_id']);
        $this->assertSame('SRV ring', $line['description']);
        $this->assertEqualsWithDelta(0.916, (float) $line['purity'], 1e-9);
        $this->assertSame(1, (int) $line['quantity']);
        $this->assertEqualsWithDelta(10.5, (float) $line['gweight'], 1e-9, 'the invoiced gross weight');
        $this->assertEqualsWithDelta($pweight, (float) $line['pweight'], 1e-9, 'gross weight × the item\'s purity');
        $this->assertEqualsWithDelta(0.0, (float) $line['totalmaking'], 1e-9, 'no making');
        $this->assertEqualsWithDelta(0.0, (float) $line['unitmaking'], 1e-9);
        $this->assertEqualsWithDelta($subtotal, (float) $line['subtotal'], 1e-9, 'subtotal = the metal value at the Rate (Ounce), not the invoiced total');
        $this->assertEqualsWithDelta($vat, (float) $line['vat'], 1e-9);
        $this->assertEqualsWithDelta($subtotal + $vat, (float) $line['total'], 1e-9);
        $this->assertSame($this->invoice, (int) $line['previousinvoiceid']);
        $this->assertSame($this->soldBarcode, (int) $line['previousbarcode']);
        $this->assertCount(1, $line['pieces']);
        $this->assertEqualsWithDelta(10.5, (float) array_values($line['pieces'])[0]['dgweight'], 1e-9, 'the one piece weighs the invoiced gross weight');
        $this->assertSame($this->invoice, (int) $page->instance()->data['original_invoice_id'], 'the credit note names the invoice');

        // a picked line is not offered again; a header change re-prices it from its making
        $this->assertSame([], InvoicedItemPicker::options($this->party, $this->home, [$this->soldBarcode]));
        $page->set('data.metalozrate', self::RATE * 2);
        $line = array_values($page->instance()->data['details'])[0];
        $this->assertEqualsWithDelta(round($pweight / (float) cfg('grams_per_ounce_rate') * self::RATE * 2, 2), (float) $line['subtotal'], 1e-9);
    }

    public function test_a_return_of_invoiced_items_saves_what_classic_entersalesreturn1_saves(): void
    {
        DB::beginTransaction();
        $page = Livewire::withQueryParams(['branch' => $this->home, 'party' => $this->party])->test(CreateSalesReturn::class)
            ->set('data.salesreturntype', 2)->set('data.salesreturntax', 1)->set('data.salesreturnrefnumber', 'SRV-1')
            ->set('data.metalozrate', self::RATE)->set('data.exchangerate', 1);
        $page->callAction($this->pickAction(), ['lines' => [$this->invoiceLine]]);
        $page->call('create')->assertHasNoFormErrors();
        $panelId = (int) DB::table('tbl_sales_return')->where('party', $this->party)->max('id');
        $this->assertGreaterThan(0, $panelId, 'the panel return is saved');
        $panel = $this->snapshot($panelId);
        DB::rollBack();

        $h = $panel['header'];
        $l = $panel['details'][0];
        $before = (int) DB::table('tbl_sales_return')->max('id');
        // what the classic page posts once its scripts ran: making blank, the JS VAT on the making (0)
        $this->post('/entersalesreturn1?party='.$this->party.'&branch='.$this->home, [
            'saveentersalesreturn' => 1, 'entersalesreturnbranch' => $this->home, 'party' => $this->party, 'date' => date('d/m/Y'),
            'salesreturntype' => 2, 'salesreturntax' => 1, 'salesreturnrefnumber' => 'SRV-1',
            'original_invoice_id' => $this->invoice, 'reason' => 'Goods returned by customer',
            'currency' => 1, 'exchangerateentersalesreturn' => 1,
            'metalozrate' => self::RATE, 'metalgrate' => $h['metalgrate'], 'metalexchangerate' => $h['metalexchangerate'], 'roundingamount' => 0,
            'item_id' => [$this->ring], 'productdesc' => ['SRV ring'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [10.5], 'productpweight' => [$l['pweight']], 'productunitmaking' => [''], 'producttotalmaking' => [''],
            'productsubtotal' => [$l['subtotal']], 'productvat' => [0], 'producttotal' => [$l['subtotal']], 'productbarcodeable' => [1],
            'productpreviousbarcode' => [$this->soldBarcode], 'productpreviousinvoiceid' => [$this->invoice],
            'dproductid' => [$this->ring], 'countrowtypes' => [0], 'dgweight' => [10.5], 'dgweighttag' => [10.5], 'dremarks' => [''], 'dlocation' => [0],
            'totalquantityshow' => 1, 'totalgweightshow' => 10.5, 'totalpweightshow' => $l['pweight'],
            'subtotalamountshow' => $l['subtotal'], 'vatamountshow' => 0, 'totalamountshow' => $l['subtotal'],
        ])->assertRedirect();
        $classicId = (int) DB::table('tbl_sales_return')->where('id', '>', $before)->where('party', $this->party)->max('id');
        $this->assertGreaterThan(0, $classicId, 'the classic return is saved');

        $this->assertEquals($this->snapshot($classicId), $panel, 'the panel saves the rows classic /entersalesreturn1 saves');
        $this->assertEqualsWithDelta(round((float) $l['subtotal'] * 0.05, 2), (float) $l['vat'], 1e-9, 'the line VAT is on its subtotal, as the server works it out');
        $this->assertCount(1, $panel['barcodes'], 'one new barcode');
    }

    public function test_enter_making_works_the_subtotal_out_and_saves_what_classic_entersalesreturn2_saves(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '']);   // no original tax invoice needed
        app(SiteConfig::class)->refresh();

        DB::beginTransaction();
        $page = Livewire::withQueryParams(['branch' => $this->home, 'making' => 1])->test(CreateSalesReturn::class)
            ->assertSet('data.making_entry', true)
            ->set('data.party', $this->party)
            ->set('data.salesreturntype', 2)->set('data.salesreturntax', 1)->set('data.salesreturnrefnumber', 'SRV-2')
            ->set('data.metalozrate', self::RATE)->set('data.exchangerate', 1);
        $key = array_key_first($page->instance()->data['details']);
        $path = "data.details.{$key}";
        $page->set("{$path}.item_id", $this->chain)
            ->set("{$path}.quantity", 2)
            ->set("{$path}.gweight", 20)
            ->set("{$path}.unitmaking", 15);

        $pweight = round(20 * 0.916, 3);
        $metal = $pweight / (float) cfg('grams_per_ounce_rate') * self::RATE;
        $line = $page->instance()->data['details'][$key];
        $this->assertEqualsWithDelta(300.0, (float) $line['totalmaking'], 1e-9, 'total making = unit making × gross weight');
        $this->assertEqualsWithDelta(round(300 + $metal, 2), (float) $line['subtotal'], 1e-9, 'subtotal = (making + metal value) / exchange rate');

        // typing the total making works the unit making out
        $page->set("{$path}.totalmaking", 310);
        $line = $page->instance()->data['details'][$key];
        $subtotal = round(310 + $metal, 2);
        $this->assertEqualsWithDelta(15.5, (float) $line['unitmaking'], 1e-9);
        $this->assertEqualsWithDelta($subtotal, (float) $line['subtotal'], 1e-9);
        $this->assertEqualsWithDelta(round($subtotal * 0.05, 2), (float) $line['vat'], 1e-9);

        $page->call('create')->assertHasNoFormErrors();
        $panelId = (int) DB::table('tbl_sales_return')->where('party', $this->party)->max('id');
        $this->assertGreaterThan(0, $panelId, 'the panel return is saved');
        $panel = $this->snapshot($panelId);
        DB::rollBack();

        $h = $panel['header'];
        $before = (int) DB::table('tbl_sales_return')->max('id');
        // the classic page's own VAT is on the making only; the server taxes the subtotal
        $this->post('/entersalesreturn2?branch='.$this->home, [
            'saveentersalesreturn' => 1, 'entersalesreturnbranch' => $this->home, 'party' => $this->party, 'date' => date('d/m/Y'),
            'salesreturntype' => 2, 'salesreturntax' => 1, 'salesreturnrefnumber' => 'SRV-2', 'reason' => 'Goods returned by customer',
            'currency' => 1, 'exchangerateentersalesreturn' => 1,
            'metalozrate' => self::RATE, 'metalgrate' => $h['metalgrate'], 'metalexchangerate' => $h['metalexchangerate'], 'roundingamount' => 0,
            'item_id' => [$this->chain], 'productdesc' => ['SRV chain'], 'productpurity' => [0.916], 'productqty' => [2],
            'productgweight' => [20], 'productpweight' => [$pweight], 'productunitmaking' => [15.5], 'producttotalmaking' => [310],
            'productsubtotal' => [$subtotal], 'productvat' => [round(310 * 0.05, 2)], 'producttotal' => [$subtotal + round(310 * 0.05, 2)], 'productbarcodeable' => [2],
            'totalquantityshow' => 2, 'totalgweightshow' => 20, 'totalpweightshow' => $pweight,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => round(310 * 0.05, 2), 'totalamountshow' => $subtotal + round(310 * 0.05, 2),
        ])->assertRedirect();
        $classicId = (int) DB::table('tbl_sales_return')->where('id', '>', $before)->where('party', $this->party)->max('id');
        $this->assertGreaterThan(0, $classicId, 'the classic return is saved');

        $this->assertEquals($this->snapshot($classicId), $panel, 'the panel saves the rows classic /entersalesreturn2 saves');
        $this->assertEqualsWithDelta(310.0, (float) $panel['header']['subtotalmaking'], 1e-9);
    }

    public function test_the_default_form_keeps_the_subtotal_driven_lines(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->home])->test(CreateSalesReturn::class)
            ->assertSet('data.making_entry', false)
            ->set('data.party', $this->party)->set('data.metalozrate', 0)->set('data.exchangerate', 1);
        $key = array_key_first($page->instance()->data['details']);
        $page->set("data.details.{$key}.item_id", $this->chain)->set("data.details.{$key}.gweight", 10)->set("data.details.{$key}.subtotal", 200);

        $line = $page->instance()->data['details'][$key];
        $this->assertEqualsWithDelta(200.0, (float) $line['totalmaking'], 1e-9, 'Unfix: the making is the typed subtotal');
        $this->assertEqualsWithDelta(20.0, (float) $line['unitmaking'], 1e-9);
        $this->assertEqualsWithDelta(210.0, (float) $line['total'], 1e-9);
    }

    // ------------------------------------------------------------------ helpers

    private function pickAction(): TestAction
    {
        return TestAction::make('addInvoicedItems')->schemaComponent('invoiced-items-actions', 'form');
    }

    /**
     * The rows a sales return saved, without the ids and times that differ between two saves.
     *
     * @return array{header: array<string, mixed>, details: list<array<string, mixed>>, barcodes: list<array<string, mixed>>, stock: list<array<string, mixed>>}
     */
    private function snapshot(int $id): array
    {
        $drop = fn (object $row, array $keys) => array_diff_key((array) $row, array_flip($keys));

        return [
            'header' => $drop(DB::table('tbl_sales_return')->where('id', $id)->first(), ['id', 'created_at', 'edited_at', 'posted_at']),
            'details' => DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->orderBy('id')->get()
                ->map(fn ($r) => $drop($r, ['id', 'salesreturn_id']))->all(),
            'barcodes' => DB::table('tbl_item_barcode')->where('in_type', 7)->where('in_ref_id', $id)->orderBy('id')->get()
                ->map(fn ($r) => $drop($r, ['id', 'in_ref_id', 'in_ref_details_id', 'barcode']))->all(),
            'stock' => DB::table('tbl_item_nonbarcode')->whereIn('item_id', [$this->ring, $this->chain])->where('branch', $this->home)->orderBy('id')->get()
                ->map(fn ($r) => $drop($r, ['id']))->all(),
        ];
    }
}
