<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceReceivedUi;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W3, "Create" from a received e-invoice: the Classic and panel create forms opened with
 * ?einvoice_inbound=ID show the banner and the pre-filled header (EInvoiceReceivedUi::prefillFor), and the saved
 * document is linked to the received one (linkAfterSave); a failed save links nothing. Self-billed kinds become
 * sales documents.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceReceivedCreateFormsTest.php
 */
class EInvoiceReceivedCreateFormsTest extends TestCase
{
    use InsertsLegacyRows;

    private const SHOP_TRN = '100123456700003';

    private const BANNER = 'Creating from received e-invoice AN-INV-2026-0142';

    private User $admin;

    private int $home;

    private int $item;

    /** Al Noor Gold Refinery LLC, TRN 100987654300003: the seller of the invoice fixture. */
    private int $alNoor;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        DB::table('tbl_config')->where('id', 1)->update([
            'closing_date' => null, 'vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'trn' => self::SHOP_TRN,
            'einvoice_start_date' => '2026-10-01',
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config(['einvoice.provider' => 'sample']);
        Storage::fake('local');
        ProviderFactory::swap(null);
        $this->refreshCaches();

        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'ERC-BAR', 'description' => 'ERC bar', 'standard_purity' => 0.999, 'actual_purity' => 0.999, 'barcodeable' => 2, 'taxable' => 1]);
        $this->alNoor = $this->row('tbl_party', ['party_name' => 'Al Noor Gold Refinery LLC', 'type' => PartyType::BUSINESS, 'contact_number' => 'ERC-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => '100987654300003', 'country' => 'AE', 'vat_registered' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        ProviderFactory::swap(null);
        $this->refreshCaches();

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

    private function upload(string $fixture = 'invoice.xml'): int
    {
        return (new InboundSync)->importXml((string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/'.$fixture)), (int) $this->admin->userid, $fixture)['id'];
    }

    private function inbound(int $id): object
    {
        return DB::table('tbl_einvoice_inbound')->where('id', $id)->first();
    }

    /** A Classic wholesale bill post (VAT 485 on 9,700 making, like the received invoice). */
    private function billPost(int $inbound, string $ref): array
    {
        return [
            'saveenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1,
            'billrefnumber' => $ref, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => '18/11/2026', 'party' => $this->alNoor, 'currency' => 1, 'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.99,
            'subtotalamountshow' => 9700, 'vatamountshow' => 485, 'totalamountshow' => 10185,
            'item_id' => [$this->item], 'productdesc' => ['ERC gold making'], 'productpurity' => [0.999], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.99], 'productunitmaking' => [970], 'producttotalmaking' => [9700],
            'productsubtotal' => [9700], 'productvat' => [485], 'producttotal' => [10185], 'productbarcodeable' => [2],
            'paymentmethod' => [], 'paymentbank' => [], 'paymentamount' => [],
            EInvoiceReceivedUi::PARAM => $inbound,
        ];
    }

    public function test_the_classic_bill_form_shows_the_banner_and_the_header(): void
    {
        $id = $this->upload();
        foreach (['/enterbillwholesale', '/enterbill'] as $page) {
            $this->get($page.'?branch='.$this->home.'&'.EInvoiceReceivedUi::PARAM.'='.$id)->assertOk()
                ->assertSee(self::BANNER)
                ->assertSee('name="einvoice_inbound" value="'.$id.'"', false)
                ->assertSee('"#billrefnumber":"AN-INV-2026-0142"', false)
                ->assertSee('"#date":"18\/11\/2026"', false)
                ->assertSee("party.val('".$this->alNoor."')", false);
        }
        // without the parameter (or with one that cannot become a bill) the form is as before
        $this->get('/enterbillwholesale?branch='.$this->home)->assertOk()->assertDontSee('Creating from received e-invoice');
        $this->get('/enterpurchasereturn?branch='.$this->home.'&'.EInvoiceReceivedUi::PARAM.'='.$id)->assertOk()->assertDontSee('Creating from received e-invoice');
        // the expense form starts in the supplier's currency
        $this->get('/enterexpense?branch='.$this->home.'&'.EInvoiceReceivedUi::PARAM.'='.$id)->assertOk()->assertSee(self::BANNER)
            ->assertSee('Supplier e-invoice AN-INV-2026-0142');
    }

    public function test_a_classic_bill_saved_from_it_is_linked_and_a_failed_save_links_nothing(): void
    {
        $id = $this->upload();

        // refused (the supplier ref is on another bill of the party already): nothing linked
        $this->row('tbl_bill', ['billtype' => 2, 'billtax' => 1, 'date' => '2026-11-01', 'party' => $this->alNoor, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1, 'vat' => 0, 'total' => 1, 'subtotalmaking' => 1, 'totalmaking' => 1, 'roundoff' => 0, 'branch' => $this->home, 'billrefnumber' => 'ERC-TAKEN']);
        $this->post('/enterbillwholesale?branch='.$this->home, $this->billPost($id, 'ERC-TAKEN'))->assertRedirect();
        $this->assertSame('new', $this->inbound($id)->status);

        $post = $this->billPost($id, 'AN-INV-2026-0142');
        $this->post('/enterbillwholesale?branch='.$this->home, $post)->assertRedirect()->assertSessionHas('swal');
        $bill = (int) DB::table('tbl_bill')->where('party', $this->alNoor)->where('billrefnumber', 'AN-INV-2026-0142')->value('id');
        $this->assertSame($post['billnumber'], $bill);
        $row = $this->inbound($id);
        $this->assertSame(['matched', 'bill', $bill], [$row->status, $row->match_type, (int) $row->match_id]);
        $this->assertSame(1, DB::table('tbl_einvoice_event')->where('event', 'linked')->where('inbound_id', $id)->count());
    }

    public function test_the_panel_bill_forms_show_the_banner_and_link_on_save(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $id = $this->upload();

        Livewire::withQueryParams([EInvoiceReceivedUi::PARAM => $id])
            ->test(CreateBillWholesale::class, ['branch' => $this->home])
            ->assertSet('einvoiceInbound', $id)
            ->assertSet('data.billrefnumber', 'AN-INV-2026-0142')
            ->assertSet('data.party', $this->alNoor)
            ->assertSet('data.date', fn ($date) => str_starts_with((string) $date, '2026-11-18'))
            ->assertSee(self::BANNER);

        $line = ['item_id' => $this->item, 'description' => 'ERC making', 'purity' => 0.999, 'quantity' => 1, 'gweight' => 10, 'taxable' => 1,
            'karat' => '', 'subtotal' => 9700, 'totalmaking' => 9700, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => []];
        Livewire::withQueryParams([EInvoiceReceivedUi::PARAM => $id])
            ->test(CreateBill::class, ['branch' => $this->home])
            ->assertSet('data.billrefnumber', 'AN-INV-2026-0142')
            ->set('data.billtype', 2)
            ->set('data.billtax', 1)
            ->set('data.metalozrate', 0)
            ->set('data.details', ['l1' => $line])
            ->call('create')->assertHasNoErrors();

        $bill = (int) DB::table('tbl_bill')->where('party', $this->alNoor)->where('billrefnumber', 'AN-INV-2026-0142')->value('id');
        $this->assertGreaterThan(0, $bill);
        $this->assertSame('2026-11-18', substr((string) DB::table('tbl_bill')->where('id', $bill)->value('date'), 0, 10));
        $row = $this->inbound($id);
        $this->assertSame(['matched', 'bill', $bill], [$row->status, $row->match_type, (int) $row->match_id]);

        // once matched it is no longer offered to a form
        Livewire::withQueryParams([EInvoiceReceivedUi::PARAM => $id])
            ->test(CreateBillWholesale::class, ['branch' => $this->home])
            ->assertSet('einvoiceInbound', null)
            ->assertDontSee('Creating from received e-invoice');
    }

    public function test_a_received_credit_note_opens_the_purchase_return_form(): void
    {
        $this->upload();
        $cn = $this->upload('credit-note.xml');
        $this->get('/enterpurchasereturn?branch='.$this->home.'&'.EInvoiceReceivedUi::PARAM.'='.$cn)->assertOk()
            ->assertSee('Creating from received e-invoice AN-CN-2026-0007')
            ->assertSee('"#purchasereturnrefnumber":"AN-CN-2026-0007"', false);
    }

    public function test_self_billed_kinds_become_sales_documents(): void
    {
        $customer = $this->row('tbl_party', ['party_name' => 'ERC Self-billing Customer', 'type' => PartyType::BUSINESS, 'contact_number' => 'ERC-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => '100333444500003', 'country' => 'AE', 'vat_registered' => 1]);
        $id = (int) DB::table('tbl_einvoice_inbound')->insertGetId([
            'provider' => 'upload', 'provider_document_id' => str_repeat('e', 64), 'source' => 'upload', 'doc_kind' => 'self_billed_invoice', 'number' => 'SB-2026-77',
            'issue_date' => '2026-11-19', 'due_date' => '2026-12-19', 'seller_trn' => '100333444500003', 'seller_name' => 'ERC Self-billing Customer', 'party_id' => $customer,
            'currency' => 'AED', 'fx_rate' => 1, 'net' => 1000, 'vat' => 50, 'total' => 1050, 'lines' => '[]', 'status' => 'new',
            'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $prefill = EInvoiceReceivedUi::prefillFor($id, 'invoice');
        $this->assertNotNull($prefill);
        $this->assertSame(['SB-2026-77', '2026-12-19'], [$prefill['type_fields']['invoicerefnumber'], $prefill['type_fields']['due_date']]);
        $this->assertStringContainsString('Creating from received e-invoice SB-2026-77 (ERC Self-billing Customer, total 1,050.00 AED)', $prefill['banner']);
        $this->assertNull(EInvoiceReceivedUi::prefillFor($id, 'bill'));

        $this->get('/createinvoice?branch='.$this->home.'&'.EInvoiceReceivedUi::PARAM.'='.$id)->assertOk()
            ->assertSee('Creating from received e-invoice SB-2026-77')
            ->assertSee('"#invoicerefnumber":"SB-2026-77"', false)
            ->assertSee('"#due_date":"19\/12\/2026"', false);

        // an ignored one is not offered
        DB::table('tbl_einvoice_inbound')->where('id', $id)->update(['status' => 'ignored']);
        $this->assertNull(EInvoiceReceivedUi::prefillFor($id, 'invoice'));
    }

    public function test_the_other_panel_create_pages_take_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $invoice = $this->upload();
        $cn = $this->upload('credit-note.xml');
        $customer = $this->row('tbl_party', ['party_name' => 'ERC Self-billing Customer', 'type' => PartyType::BUSINESS, 'contact_number' => 'ERC-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => '100333444500003', 'country' => 'AE', 'vat_registered' => 1]);
        $selfBilled = fn (string $kind, string $number) => (int) DB::table('tbl_einvoice_inbound')->insertGetId([
            'provider' => 'upload', 'provider_document_id' => hash('sha256', $number), 'source' => 'upload', 'doc_kind' => $kind, 'number' => $number,
            'issue_date' => '2026-11-19', 'due_date' => '2026-12-19', 'seller_trn' => '100333444500003', 'seller_name' => 'ERC Self-billing Customer', 'party_id' => $customer,
            'currency' => 'AED', 'fx_rate' => 1, 'net' => 1000, 'vat' => 50, 'total' => 1050, 'lines' => '[]', 'status' => 'new',
            'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sbInvoice = $selfBilled('self_billed_invoice', 'SB-INV-1');
        $sbCredit = $selfBilled('self_billed_credit_note', 'SB-CN-1');
        $query = fn (int $id) => ['branch' => $this->home, EInvoiceReceivedUi::PARAM => $id];

        Livewire::withQueryParams($query($invoice))->test(CreateExpense::class)
            ->assertSet('einvoiceInbound', $invoice)->assertSet('data.party', $this->alNoor)
            ->assertSet('data.memo', fn ($memo) => str_contains((string) $memo, 'AN-INV-2026-0142'))->assertSee(self::BANNER);
        Livewire::withQueryParams($query($cn))->test(CreatePurchaseReturn::class)
            ->assertSet('einvoiceInbound', $cn)->assertSet('data.purchasereturnrefnumber', 'AN-CN-2026-0007')->assertSee('Creating from received e-invoice AN-CN-2026-0007');
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            Livewire::withQueryParams($query($sbInvoice))->test($page)
                ->assertSet('einvoiceInbound', $sbInvoice)->assertSet('data.invoicerefnumber', 'SB-INV-1')->assertSet('data.party', $customer)
                ->assertSee('Creating from received e-invoice SB-INV-1');
        }
        Livewire::withQueryParams($query($sbCredit))->test(CreateSalesReturn::class)
            ->assertSet('einvoiceInbound', $sbCredit)->assertSet('data.salesreturnrefnumber', 'SB-CN-1')->assertSee('Creating from received e-invoice SB-CN-1');
        // a purchase form does not take a self-billed document
        Livewire::withQueryParams($query($sbInvoice))->test(CreatePurchaseReturn::class)->assertSet('einvoiceInbound', null);
    }
}
