<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\ReceivedEInvoices;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceReceivedUi;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W3 screens, "Received e-invoices": Classic /einvoicereceived (+ its POST actions) and the panel's
 * VAT Filing › Received e-invoices — rendering for managers and for VAT report users without einvoice_inbound,
 * Fetch now with the sample provider, Upload XML (duplicate, wrong buyer TRN), Match with and without differences,
 * Ignore / Restore, Unmatch refused once posted, Set supplier, the XML download, the purchases waiting for theirs,
 * and self-billed kinds going to our sales side. (The create forms: EInvoiceReceivedCreateFormsTest; badges +
 * settings: EInvoiceReceivedBadgesSettingsTest.)
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceReceivedScreensTest.php
 */
class EInvoiceReceivedScreensTest extends TestCase
{
    use InsertsLegacyRows;

    private const SHOP_TRN = '100123456700003';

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
            'closing_date' => null, 'vat_rate' => 5, 'amount_accuracy' => 2, 'trn' => self::SHOP_TRN,
            'einvoice_start_date' => '2026-10-01', 'einvoice_taxpayer_id' => '', 'einvoice_grant_id' => '',
            'einvoice_inbound_cursor' => null, 'einvoice_inbound_last_sync' => null,
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config(['einvoice.provider' => 'sample']);
        Storage::fake('local');
        ProviderFactory::swap(null);
        $this->refreshCaches();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'ERS-BAR', 'description' => 'ERS bar', 'standard_purity' => 0.999, 'actual_purity' => 0.999, 'barcodeable' => 2, 'taxable' => 1]);
        $this->alNoor = $this->party('Al Noor Gold Refinery LLC', '100987654300003');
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

    // ---- helpers --------------------------------------------------------------------------------

    private function party(string $name, string $trn): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'type' => PartyType::BUSINESS, 'contact_number' => 'ERS-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => $trn, 'country' => 'AE', 'vat_registered' => 1]);
    }

    private function bill(int $party, float $net, float $vat, string $date, string $ref = ''): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'subtotalmaking' => $net, 'totalmaking' => $net + $vat,
            'roundoff' => 0, 'branch' => $this->home, 'billrefnumber' => $ref]);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'totalmaking' => $net, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/'.$name));
    }

    /** The invoice fixture (AN-INV-2026-0142, 2026-11-18, 9,700 + 485 = 10,185 AED, Al Noor) uploaded. */
    private function upload(): int
    {
        return (new InboundSync)->importXml($this->fixture('invoice.xml'), (int) $this->admin->userid, 'invoice.xml')['id'];
    }

    private function rowStatus(int $id): string
    {
        return (string) DB::table('tbl_einvoice_inbound')->where('id', $id)->value('status');
    }

    /** A user whose role opens the VAT report but has no einvoice_inbound. */
    private function vatReportUser(): User
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'ERS VAT viewer', 'allowedurls' => 'vatreport.php']);
        $id = (int) DB::table('tbl_user')->insertGetId(['username' => 'ers-vat', 'useremail' => 'ers-vat@example.com', 'password' => 'x',
            'branch' => $this->home, 'role' => $role, 'deleted' => 0]);
        LegacyAccess::flush();

        return User::where('userid', $id)->firstOrFail();
    }

    // ---- rendering ------------------------------------------------------------------------------

    public function test_both_pages_render_with_the_connection_tiles_and_tabs(): void
    {
        $id = $this->upload();
        $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');

        $this->get('/einvoicereceived')->assertOk()
            ->assertSee('Received e-invoices')->assertSee('Sample data')->assertSee('Sample — test data')
            ->assertSee('Fetch now')->assertSee('Upload e-invoice XML')->assertSee('Test connection')
            ->assertSee('For review')->assertSee('Purchases without a received e-invoice')->assertSee('Unknown suppliers')
            ->assertSee('AN-INV-2026-0142')->assertSee('100%')->assertSee('Match / Add');
        $this->get('/einvoicereceived?tab=matched')->assertOk();
        $this->get('/einvoicereceived?tab=ignored')->assertOk();
        $this->get('/einvoicereceived?tab=waiting')->assertOk()->assertSee('Days waiting');
        $this->get('/einvoicereceived?show='.$id)->assertOk()->assertSee('id="ejrDetail"', false)
            ->assertSee('Gold')->assertSee('ejrCandidates', false)->assertSee('Download XML')->assertSee('History');

        $this->get('/admin/reports/received-e-invoices')->assertOk()->assertSee('Received e-invoices')->assertSee('Sample — test data')
            ->assertSee('AN-INV-2026-0142')->assertSee('Purchases without a received e-invoice');
        $this->get('/admin/reports/received-e-invoices?tab=waiting')->assertOk()->assertSee('Days waiting');
        $this->get('/admin/reports/received-e-invoices?tab=matched')->assertOk();

        // the sidebars
        $this->get('/einvoicing')->assertSee(url('/einvoicereceived'), false);
        $this->assertSame('VAT Filing', ReceivedEInvoices::getNavigationGroup());
    }

    public function test_a_vat_report_user_without_the_permission_sees_no_actions(): void
    {
        $id = $this->upload();
        $this->actingAs($this->vatReportUser());

        $this->get('/einvoicereceived?show='.$id)->assertOk()->assertSee('AN-INV-2026-0142')
            ->assertDontSee('id="ejrFetch"', false)->assertDontSee('ejr-match', false)->assertDontSee('id="ejrIgnore"', false)->assertSee('Details');
        $this->post('/einvoicereceivedfetch')->assertSessionHas('swal', fn ($s) => str_contains($s['text'], 'not allowed'));
        $this->post('/einvoicereceivedignore', ['id' => $id, 'reason' => 'Test'])->assertSessionHas('swal');
        $this->assertSame('new', $this->rowStatus($id));

        Livewire::test(ReceivedEInvoices::class)->assertOk()
            ->assertActionHidden('fetchNow')->assertActionHidden('uploadXml')
            ->assertActionHidden(TestAction::make('match')->table(DB::table('tbl_einvoice_inbound')->find($id)->id))
            ->assertActionHidden(TestAction::make('ignore')->table($id));
    }

    // ---- fetch / upload -------------------------------------------------------------------------

    public function test_fetch_now_with_the_sample_provider_adds_rows_in_both_uis(): void
    {
        $this->post('/einvoicereceivedfetch')->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success' && str_contains($s['text'], '5 new'));
        $this->assertSame(5, DB::table('tbl_einvoice_inbound')->where('provider', 'sample')->count());
        $this->assertNotNull(DB::table('tbl_config')->where('id', 1)->value('einvoice_inbound_last_sync'));

        // again from the panel: nothing new
        Livewire::test(ReceivedEInvoices::class)->callAction('fetchNow')->assertNotified('Fetched from the e-invoicing provider');
        $this->assertSame(5, DB::table('tbl_einvoice_inbound')->count());

        // an unknown provider: not connected, with the settings hint
        config(['einvoice.provider' => 'nope']);
        $this->assertSame('unconfigured', EInvoiceReceivedUi::connection()['mode']);
        $this->post('/einvoicereceivedfetch')->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'General Settings'));
        $this->post('/einvoicereceivedtest')->assertSessionHas('swal', fn ($s) => $s['title'] === 'Not connected');
        config(['einvoice.provider' => 'sample']);
        $this->post('/einvoicereceivedtest')->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success' && str_contains($s['title'], 'Sample data'));
    }

    public function test_the_sync_messages_name_the_error(): void
    {
        $this->assertStringContainsString('no document credit left; document inv_9 is held',
            EInvoiceReceivedUi::syncMessage(['error_code' => 'no_credit', 'held_document_id' => 'inv_9', 'error' => 'x'])['text']);
        $this->assertStringContainsString('try again in 30 s', EInvoiceReceivedUi::syncMessage(['error_code' => 'rate_limited', 'error' => 'Retry after 30 seconds'])['text']);
        $this->assertStringContainsString('refused the credentials', EInvoiceReceivedUi::syncMessage(['error_code' => 'auth', 'error' => 'bad key'])['text']);
    }

    public function test_upload_xml_in_both_uis_with_duplicate_and_wrong_buyer(): void
    {
        $file = UploadedFile::fake()->createWithContent('AN-INV-2026-0142.xml', $this->fixture('invoice.xml'));
        $this->post('/einvoicereceivedupload', ['xmlfile' => $file])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Uploaded' && str_contains($s['text'], 'AN-INV-2026-0142'));
        $this->assertSame(1, DB::table('tbl_einvoice_inbound')->count());

        $again = UploadedFile::fake()->createWithContent('again.xml', $this->fixture('invoice.xml'));
        $this->post('/einvoicereceivedupload', ['xmlfile' => $again])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Received already');
        $this->assertSame(1, DB::table('tbl_einvoice_inbound')->count());

        $this->post('/einvoicereceivedupload', ['xmlfile' => UploadedFile::fake()->createWithContent('note.txt', 'x')])
            ->assertSessionHas('swal', fn ($s) => str_contains($s['text'], '.xml'));

        // the panel: the credit note
        Livewire::test(ReceivedEInvoices::class)
            ->callAction('uploadXml', ['xml' => [UploadedFile::fake()->createWithContent('credit-note.xml', $this->fixture('credit-note.xml'))]])
            ->assertNotified('Uploaded');
        $this->assertSame(2, DB::table('tbl_einvoice_inbound')->count());

        // another shop's TRN
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100999999900003']);
        $this->refreshCaches();
        DB::table('tbl_einvoice_inbound')->delete();
        $this->post('/einvoicereceivedupload', ['xmlfile' => UploadedFile::fake()->createWithContent('x.xml', $this->fixture('invoice.xml'))])
            ->assertSessionHas('swal', fn ($s) => $s['title'] === 'Not uploaded' && str_contains($s['text'], 'not addressed to this shop'));
    }

    // ---- match / ignore / unmatch ---------------------------------------------------------------

    public function test_classic_match_exact_and_with_differences_needing_confirmation(): void
    {
        $id = $this->upload();
        $close = $this->bill($this->alNoor, 9700, 485.50, '2026-11-19', 'AN-INV-2026-0142');

        // differences: sent to the confirmation, nothing matched
        $this->post('/einvoicereceivedmatch', ['id' => $id, 'doc' => 'bill:'.$close])
            ->assertRedirectContains('confirm=bill%3A'.$close)->assertSessionHas('swal', fn ($s) => $s['title'] === 'Check the differences');
        $this->assertSame('new', $this->rowStatus($id));
        $this->get('/einvoicereceived?tab=new&show='.$id.'&confirm=bill:'.$close)->assertOk()
            ->assertSee('I accept these differences')->assertSee('ejrConfirm', false)->assertSee('485.50');
        // without the tick: refused
        $this->post('/einvoicereceivedmatch', ['id' => $id, 'doc' => 'bill:'.$close, 'confirm' => 1]);
        $this->assertSame('new', $this->rowStatus($id));
        // accepted
        $this->post('/einvoicereceivedmatch', ['id' => $id, 'doc' => 'bill:'.$close, 'confirm' => 1, 'accept' => 1])
            ->assertSessionHas('swal', fn ($s) => $s['title'] === 'Matched');
        $this->assertSame(['matched', 'bill', $close], [$this->rowStatus($id), DB::table('tbl_einvoice_inbound')->where('id', $id)->value('match_type'), (int) DB::table('tbl_einvoice_inbound')->where('id', $id)->value('match_id')]);
        $this->get('/einvoicereceived?tab=matched')->assertSee('AN-INV-2026-0142')->assertSee(\App\Support\PostedDocument::number('bill', DB::table('tbl_bill')->find($close)));

        // unmatch while a draft, then exact match
        $this->post('/einvoicereceivedunmatch', ['id' => $id])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Unmatched');
        $exact = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $this->post('/einvoicereceivedmatch', ['id' => $id, 'doc' => 'bill:'.$exact])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Matched');

        // posted: unmatch refused with the reason
        DB::table('tbl_bill')->where('id', $exact)->update(['posted_at' => now(), 'posted_by' => $this->admin->userid]);
        PostedDocument::forget();
        $this->post('/einvoicereceivedunmatch', ['id' => $id])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Not unmatched' && str_contains($s['text'], 'posted for e-invoicing'));
        $this->assertSame('matched', $this->rowStatus($id));
        $this->get('/einvoicereceived?tab=matched&show='.$id)->assertSee('can no longer be undone');
    }

    public function test_panel_match_with_differences_ignore_restore_and_unmatch(): void
    {
        $id = $this->upload();
        $close = $this->bill($this->alNoor, 9700, 485.50, '2026-11-19', 'AN-INV-2026-0142');

        $page = Livewire::test(ReceivedEInvoices::class);
        $page->callAction(TestAction::make('match')->table($id), ['doc' => 'bill:'.$close, 'accept' => false])->assertNotified('Check the differences');
        $this->assertSame('new', $this->rowStatus($id));
        Livewire::test(ReceivedEInvoices::class)->callAction(TestAction::make('match')->table($id), ['doc' => 'bill:'.$close, 'accept' => true])->assertNotified('Matched');
        $this->assertSame('matched', $this->rowStatus($id));

        $page = Livewire::test(ReceivedEInvoices::class, ['tab' => 'matched']);
        $page->callAction(TestAction::make('unmatch')->table($id))->assertNotified('Unmatched');
        $this->assertSame('new', $this->rowStatus($id));

        $page = Livewire::test(ReceivedEInvoices::class);
        $page->callAction(TestAction::make('ignore')->table($id), ['reason' => 'Test document', 'note' => 'sandbox'])->assertNotified('Ignored');
        $this->assertSame('Test document — sandbox', DB::table('tbl_einvoice_inbound')->where('id', $id)->value('ignore_reason'));
        Livewire::test(ReceivedEInvoices::class, ['tab' => 'ignored'])->callAction(TestAction::make('restore')->table($id))->assertNotified('Restored');
        $this->assertSame('new', $this->rowStatus($id));

        // posted: refused
        $this->assertTrue(InboundMatcher::match($id, 'bill', $close, (int) $this->admin->userid, true)['ok']);
        DB::table('tbl_bill')->where('id', $close)->update(['posted_at' => now(), 'posted_by' => $this->admin->userid]);
        PostedDocument::forget();
        Livewire::test(ReceivedEInvoices::class, ['tab' => 'matched'])->callAction(TestAction::make('unmatch')->table($id))->assertNotified('Not unmatched');
        $this->assertSame('matched', $this->rowStatus($id));

        // the details slide-over
        Livewire::test(ReceivedEInvoices::class, ['tab' => 'matched'])->mountAction(TestAction::make('details')->table($id))
            ->assertMountedActionModalSee(['Matched to', 'History', 'Download XML', 'Totals (AED)']);
    }

    public function test_classic_ignore_restore_set_supplier_and_xml(): void
    {
        $id = $this->upload();
        $this->post('/einvoicereceivedignore', ['id' => $id, 'reason' => 'Duplicate — received twice', 'note' => 'same as e-mail'])
            ->assertSessionHas('swal', fn ($s) => $s['title'] === 'Ignored');
        $this->assertSame(['ignored', 'Duplicate — received twice — same as e-mail'], [$this->rowStatus($id), DB::table('tbl_einvoice_inbound')->where('id', $id)->value('ignore_reason')]);
        $this->get('/einvoicereceived?tab=ignored')->assertSee('Duplicate — received twice');
        $this->post('/einvoicereceivedrestore', ['id' => $id])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Restored');
        $this->assertSame('new', $this->rowStatus($id));

        $other = $this->party('Al Noor Gold (Sharjah)', '');
        $this->post('/einvoicereceivedparty', ['id' => $id, 'party' => $other])->assertSessionHas('swal', fn ($s) => $s['title'] === 'Saved');
        $this->assertSame($other, (int) DB::table('tbl_einvoice_inbound')->where('id', $id)->value('party_id'));

        $response = $this->get('/einvoicereceivedxml?id='.$id)->assertOk();
        $this->assertStringContainsString('AN-INV-2026-0142', $response->getContent());
        $this->assertStringContainsString('AN-INV-2026-0142.xml', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_an_unknown_supplier_offers_create_supplier_and_is_recognised_after(): void
    {
        DB::table('tbl_party')->where('id', $this->alNoor)->update(['trn' => '']);
        $id = $this->upload();
        $this->assertNull(DB::table('tbl_einvoice_inbound')->where('id', $id)->value('party_id'));
        $this->get('/einvoicereceived')->assertSee('New supplier');
        $this->get('/einvoicereceived?show='.$id)->assertSee('id="ejrCreateParty"', false)->assertSee('Create supplier');
        $this->assertSame(1, InboundMatcher::tiles()['unknown_suppliers']);

        // the party gets its TRN (Add Party modal): the page recognises it
        DB::table('tbl_party')->where('id', $this->alNoor)->update(['trn' => '100987654300003']);
        $this->get('/einvoicereceived')->assertOk();
        $this->assertSame($this->alNoor, (int) DB::table('tbl_einvoice_inbound')->where('id', $id)->value('party_id'));
    }

    public function test_create_links_open_the_create_forms(): void
    {
        $id = $this->upload();
        $classic = EInvoiceReceivedUi::createOptions($id);
        $this->assertSame(['bill', 'bill', 'expense'], array_column($classic, 'type'));
        $this->assertStringContainsString('/enterbillwholesale?branch=', $classic[0]['url']);
        $this->assertStringContainsString(EInvoiceReceivedUi::PARAM.'='.$id, $classic[0]['url']);
        $this->get('/einvoicereceived?show='.$id)->assertSee('ejr-create', false)->assertSee('Purchase bill (wholesale)');

        $panel = EInvoiceReceivedUi::createOptions($id, true);
        $this->assertStringContainsString('/admin/bills/create-wholesale?'.EInvoiceReceivedUi::PARAM.'='.$id, $panel[0]['url']);
        Livewire::test(ReceivedEInvoices::class)->callAction(TestAction::make('createFrom')->table($id), ['target' => $panel[0]['url']])
            ->assertRedirect($panel[0]['url']);
    }

    // ---- waiting list ---------------------------------------------------------------------------

    public function test_the_purchases_without_a_received_einvoice_list(): void
    {
        $waiting = $this->bill($this->alNoor, 500, 25, '2026-11-10', 'WAIT-1');
        $matched = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $this->assertTrue(InboundMatcher::match($this->upload(), 'bill', $matched, (int) $this->admin->userid)['ok']);
        $number = PostedDocument::number('bill', DB::table('tbl_bill')->find($waiting));
        $matchedNumber = PostedDocument::number('bill', DB::table('tbl_bill')->find($matched));

        $this->get('/einvoicereceived?tab=waiting')->assertOk()->assertSee($number)->assertDontSee('>'.$matchedNumber.'<', false)
            ->assertSee(url('/viewbillwholesale?id='.$waiting), false);
        Livewire::test(ReceivedEInvoices::class, ['tab' => 'waiting'])->assertOk()
            ->assertCanSeeTableRecords([\App\Models\EInvoiceRegisterRow::withoutReceived()->where('doc_id', $waiting)->where('doc_type', 'bill')->firstOrFail()]);
        $this->assertGreaterThanOrEqual(1, InboundMatcher::tiles()['without_received']);
    }

    // ---- self-billed kinds are sales ------------------------------------------------------------

    public function test_self_billed_kinds_map_to_our_sales_documents(): void
    {
        $customer = $this->party('Gulf Buyer Jewels LLC', '100555000100003');
        $invoice = $this->row('tbl_invoice', ['invoicetype' => 1, 'invoicetax' => 1, 'invoicerefnumber' => 'SB-77', 'date' => '2026-11-15', 'party' => $customer,
            'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 1000, 'totalmaking' => 1050,
            'roundoff' => 0, 'branch' => $this->home, 'debit_note_of' => 0]);
        $debitNote = $this->row('tbl_invoice', ['invoicetype' => 1, 'invoicetax' => 1, 'invoicerefnumber' => 'SB-77', 'date' => '2026-11-15', 'party' => $customer,
            'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 1000, 'totalmaking' => 1050,
            'roundoff' => 0, 'branch' => $this->home, 'debit_note_of' => $invoice]);
        $id = (int) DB::table('tbl_einvoice_inbound')->insertGetId([
            'provider' => 'sample', 'provider_document_id' => 'sb-1', 'source' => 'provider', 'doc_kind' => InboundDocument::SELF_BILLED_INVOICE, 'number' => 'SB-77',
            'issue_date' => '2026-11-15', 'seller_trn' => '100555000100003', 'seller_name' => 'Gulf Buyer Jewels LLC', 'party_id' => $customer, 'currency' => 'AED',
            'net' => 1000, 'vat' => 50, 'total' => 1050, 'status' => 'new', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame([PostedDocument::INVOICE], InboundMatcher::MATCH_TYPES[InboundDocument::SELF_BILLED_INVOICE]);
        $this->assertSame([PostedDocument::SALES_RETURN], InboundMatcher::MATCH_TYPES[InboundDocument::SELF_BILLED_CREDIT_NOTE]);
        $candidates = InboundMatcher::candidates($id);
        $keys = array_map(fn ($c) => $c['type'].':'.$c['id'], $candidates);
        $this->assertSame('invoice:'.$invoice, $keys[0]);
        $this->assertNotContains('invoice:'.$debitNote, $keys); // a debit note is not a self-billed invoice's match
        $this->assertContains('Same customer', $candidates[0]['reasons']);
        $this->assertSame(100, $candidates[0]['score']);
        $prefill = InboundMatcher::prefill($id);
        $this->assertSame([PostedDocument::INVOICE], $prefill['target_types']);
        $this->assertTrue($prefill['sales']);
        $this->assertSame('SB-77', $prefill['fields']['invoice']['invoicerefnumber']);
        $this->assertFalse(InboundMatcher::match($id, 'bill', $this->bill($customer, 1000, 50, '2026-11-15'), (int) $this->admin->userid)['ok']);

        $this->get('/einvoicereceived')->assertSee('Self-billed invoice')->assertSee('from a customer');
        $this->get('/einvoicereceived?show='.$id)->assertSee('Customer (issued it, self-billing)')->assertSee('Sales invoice');
        $this->assertTrue(InboundMatcher::match($id, 'invoice', $invoice, (int) $this->admin->userid)['ok']);
        $this->assertSame($id, (int) InboundMatcher::receivedFor('invoice', $invoice)->id);
        $this->assertStringContainsString('Customer self-billed e-invoice SB-77 received', EInvoiceReceivedUi::receivedState('invoice', DB::table('tbl_invoice')->find($invoice))['label']);

        // a self-billed credit note goes to a sales return
        $return = $this->row('tbl_sales_return', ['salesreturntype' => 1, 'salesreturntax' => 1, 'salesreturnrefnumber' => 'SBC-3', 'original_invoice_id' => $invoice,
            'date' => '2026-11-16', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'vat' => 5, 'total' => 105,
            'subtotalmaking' => 100, 'totalmaking' => 105, 'roundoff' => 0, 'branch' => $this->home]);
        $cn = (int) DB::table('tbl_einvoice_inbound')->insertGetId([
            'provider' => 'sample', 'provider_document_id' => 'sb-2', 'source' => 'provider', 'doc_kind' => InboundDocument::SELF_BILLED_CREDIT_NOTE, 'number' => 'SBC-3',
            'previous_number' => 'SB-77', 'issue_date' => '2026-11-16', 'seller_trn' => '100555000100003', 'party_id' => $customer, 'currency' => 'AED',
            'net' => 100, 'vat' => 5, 'total' => 105, 'status' => 'new', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame('salesreturn:'.$return, InboundMatcher::candidates($cn)[0]['type'].':'.InboundMatcher::candidates($cn)[0]['id']);
        $cnPrefill = InboundMatcher::prefill($cn);
        $this->assertSame([PostedDocument::SALES_RETURN], $cnPrefill['target_types']);
        $this->assertSame($invoice, $cnPrefill['original_invoice_id']);
        $this->assertSame('SBC-3', $cnPrefill['fields']['salesreturn']['salesreturnrefnumber']);
    }
}
