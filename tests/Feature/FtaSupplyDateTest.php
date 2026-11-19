<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\EditInvoice;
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
 * FTA plan R1.3: the date of supply on the Classic invoice pages (createinvoice, createinvoice1/2,
 * createinvoicewholesale, editinvoice, editinvoice1/2). The field shows the invoice date; another day
 * is checked strictly (ClassicDocumentInput::isDate), stored in tbl_invoice.supply_date (null when it is
 * the invoice date, as the panel stores it), printed on the tax invoice and kept in the audit log.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaSupplyDateTest.php
 */
class FtaSupplyDateTest extends TestCase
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

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'SDT-CHAIN', 'description' => 'SDT chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'SDT Customer', 'type' => 1, 'contact_number' => 'SDT-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'SDT Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function form(array $extra = []): array
    {
        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => '10/05/2032', 'party' => $this->party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['SDT chain'],
            'productpurity' => [0.916], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [9.16],
            'productunitmaking' => [100], 'producttotalmaking' => [1000], 'productsubtotal' => [1000], 'productvat' => [50], 'producttotal' => [1050],
            'subtotalamountshow' => 1000, 'vatamountshow' => 50, 'totalamountshow' => 1050, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
        ];
    }

    private function newest(): object
    {
        return DB::table('tbl_invoice')->where('party', $this->party)->orderByDesc('id')->first();
    }

    public function test_every_classic_invoice_page_has_the_field(): void
    {
        foreach (['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->home)->assertOk()->assertSee('name="supply_date"', false)->assertSee('Date of supply');
        }

        $this->post('/createinvoice?branch='.$this->home, $this->form(['supply_date' => '12/05/2032']))->assertRedirect();
        $id = (int) $this->newest()->id;
        foreach (['editinvoice', 'editinvoice1', 'editinvoice2'] as $page) {
            $this->get('/'.$page.'?id='.$id)->assertOk()->assertSee('name="supply_date"', false)->assertSee('value="12/05/2032"', false);
        }
    }

    public function test_the_classic_date_of_supply_is_checked_saved_printed_and_audited(): void
    {
        // the invoice date itself (what the field shows by default) or a blank: nothing stored
        $this->post('/createinvoice?branch='.$this->home, $this->form(['supply_date' => '10/05/2032']))->assertRedirect();
        $this->assertNull($this->newest()->supply_date);
        $this->post('/createinvoice?branch='.$this->home, $this->form(['supply_date' => '']))->assertRedirect();
        $this->assertNull($this->newest()->supply_date);

        // not a real date: refused, nothing saved
        $before = (int) DB::table('tbl_invoice')->max('id');
        $this->post('/createinvoice?branch='.$this->home, $this->form(['supply_date' => '31/02/2032']))
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'date of supply'));
        $this->assertSame($before, (int) DB::table('tbl_invoice')->max('id'));

        // another day: stored, printed, in the audit snapshot
        $this->post('/createinvoice?branch='.$this->home, $this->form(['supply_date' => '14/05/2032']))->assertRedirect();
        $invoice = $this->newest();
        $this->assertSame('2032-05-14', substr((string) $invoice->supply_date, 0, 10));
        // printed only in the FTA tax-invoice layout (Settings > General > Tax); the existing layout, the
        // default, has no such line
        DB::table('tbl_config')->where('id', 1)->update(['print_fta_layout' => 0]);
        app(SiteConfig::class)->refresh();
        $this->get('/invoice?id='.$invoice->id)->assertOk()->assertDontSee('Date of Supply')->assertDontSee('14/May/2032');
        DB::table('tbl_config')->where('id', 1)->update(['print_fta_layout' => 1]);
        app(SiteConfig::class)->refresh();
        $this->get('/invoice?id='.$invoice->id)->assertOk()->assertSee('Date of Supply')->assertSee('14/May/2032');
        $added = DB::table('tbl_invoice_audit')->where('invoice_id', $invoice->id)->where('action', 'Added')->first();
        $this->assertSame('2032-05-14', substr((string) json_decode($added->snapshot_json, true)['supply_date'], 0, 10));

        // the edit page: a new day is saved and logged before / after
        $edit = ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1, 'credit' => 0]
            + array_diff_key($this->form(['supply_date' => '20/05/2032']), array_flip(['savecreateinvoice', 'createinvoicebranch', 'exchangeratecreateinvoice']));
        $this->post('/editinvoice?id='.$invoice->id, $edit)->assertRedirect();
        $this->assertSame('2032-05-20', substr((string) DB::table('tbl_invoice')->where('id', $invoice->id)->value('supply_date'), 0, 10));
        $edited = DB::table('tbl_invoice_audit')->where('invoice_id', $invoice->id)->where('action', 'Edited')->latest('id')->first();
        $this->assertStringContainsString('Date of supply: 14/May/2032 -> 20/May/2032', $edited->summary);

        // the edit page refuses a bad one too
        $this->post('/editinvoice?id='.$invoice->id, array_merge($edit, ['supply_date' => '2032-13-01']))
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'date of supply'));
    }

    public function test_the_wholesale_page_and_the_panel_keep_it_too(): void
    {
        $wholesale = $this->form(['supply_date' => '11/05/2032', 'productsubtotal' => [100], 'producttotalmaking' => [100], 'productunitmaking' => [10], 'productvat' => [5], 'producttotal' => [105]]);
        $wholesale['invoicenumber'] = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->home);
        $this->post('/createinvoicewholesale', $wholesale)->assertRedirect();
        $invoice = $this->newest();
        $this->assertSame('2032-05-11', substr((string) $invoice->supply_date, 0, 10));

        // the panel edit page shows it and saves a change (audited with the same field)
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $retail = $this->form(['supply_date' => '12/05/2032']);
        $this->post('/createinvoice?branch='.$this->home, $retail)->assertRedirect();
        $id = (int) $this->newest()->id;
        Livewire::test(EditInvoice::class, ['record' => $id])
            ->assertSet('data.supply_date', fn ($value) => str_starts_with((string) $value, '2032-05-12'))
            ->set('data.supply_date', '2032-05-13')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('2032-05-13', substr((string) DB::table('tbl_invoice')->where('id', $id)->value('supply_date'), 0, 10));
        $edited = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Edited')->latest('id')->first();
        $this->assertStringContainsString('Date of supply: 12/May/2032 -> 13/May/2032', $edited->summary);
    }
}
