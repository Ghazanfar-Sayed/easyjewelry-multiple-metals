<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\InvoiceMath;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: Edit Invoice (panel + Classic /editinvoice) has an editable Unit Making per line, as the
 * wholesale page has: typing it makes the subtotal the line's metal value + unit making × gross weight
 * (InvoiceMath::recomputeLine, trigger 'unitmaking' on a retail-maths line).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/InvoiceUnitMakingEditTest.php
 */
class InvoiceUnitMakingEditTest extends TestCase
{
    use InsertsLegacyRows;

    private int $home;

    private int $item;

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null, 'classic_ui' => 1]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'UME-CHAIN', 'description' => 'UME chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'UME Customer', 'type' => 1, 'contact_number' => 'UME-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'UME Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_typing_unit_making_prices_the_line_from_the_metal_value(): void
    {
        $header = InvoiceMath::header(['metalozrate' => 2000, 'metalexchangerate' => InvoiceMath::usdAedRate(), 'exchangerate' => 1, 'invoicetax' => 2]);
        $row = ['purity' => '0.75', 'gweight' => '10', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 1];

        $metalvalue = -InvoiceMath::num(InvoiceMath::recomputeLine($row, $header, InvoiceMath::RETAIL)['totalmaking']);
        $line = InvoiceMath::recomputeLine($row + ['unitmaking' => '5'], $header, InvoiceMath::RETAIL, 'unitmaking');

        $this->assertSame('5.00', $line['unitmaking']);
        $this->assertSame('50.00', $line['totalmaking']);
        $this->assertEqualsWithDelta($metalvalue + 50, InvoiceMath::num($line['subtotal']), 0.006);
    }

    public function test_the_edit_pages_change_a_lines_unit_making(): void
    {
        $this->post('/createinvoice?branch='.$this->home, [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => '10/05/2032', 'party' => $this->party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['UME chain'],
            'productpurity' => [0.916], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [9.16],
            'productunitmaking' => [100], 'producttotalmaking' => [1000], 'productsubtotal' => [1000], 'productvat' => [50], 'producttotal' => [1050],
            'subtotalamountshow' => 1000, 'vatamountshow' => 50, 'totalamountshow' => 1050, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
        ])->assertRedirect();
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');

        // Classic: the input is shown and editable, with its handler
        $this->get('/editinvoice?id='.$id)->assertOk()
            ->assertSee('Unit Making / Subtotal Making')
            ->assertSee('placeholder="Unit Making" title="Unit Making" >', false)
            ->assertSee("on('change','.punitmaking'", false);

        // panel: 120 a gram on 10 g at a zero metal rate = 1,200 making = the subtotal, 5% VAT on it
        $page = Livewire::test(EditInvoice::class, ['record' => $id]);
        $key = array_key_first($page->get('data.items'));
        $page->set("data.items.{$key}.unitmaking", '120')
            ->assertSet("data.items.{$key}.totalmaking", '1200.00')
            ->assertSet("data.items.{$key}.subtotal", '1200.00')
            ->assertSet("data.items.{$key}.total", '1260.00')
            ->call('save')
            ->assertHasNoErrors();

        $line = DB::table('tbl_invoice_details')->where('invoice_id', $id)->first();
        $this->assertEqualsWithDelta(120, (float) $line->unitmaking, 0.001);
        $this->assertEqualsWithDelta(1200, (float) $line->subtotal, 0.001);
        $this->assertEqualsWithDelta(1260, (float) DB::table('tbl_invoice')->where('id', $id)->value('total'), 0.001);
    }
}
