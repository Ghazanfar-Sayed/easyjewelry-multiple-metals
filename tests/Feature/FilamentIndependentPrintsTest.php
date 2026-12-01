<?php

namespace Tests\Feature;

use App\Filament\Pages\AuditLog;
use App\Filament\Pages\BackupSettings;
use App\Filament\Pages\Help;
use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Pages\Reports\FtaAuditFile;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\SystemAuditLog;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\User;
use App\Services\BackupService;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\MetalRates;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\DebitNote;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The panel stands on its own for its prints, downloads and background calls: every one the panel took
 * from a Classic route has an /admin twin with the same checks, and the panel pages link to the twin.
 *
 *   prints     /admin/print/tax-debit-note/{id}, corporate-tax, help, auditor-guide
 *   downloads  /admin/download/audit-log, system-audit-log, vat-return-file, fta-audit-file,
 *              received-e-invoice/{id}, backup
 *   ajax       /admin/ajax/ajaxeditpresence, ajaxupdatekaratrate, ajaxupdateactualmetalrate,
 *              ajaxsynckaratrates, ajaxupdateinvoicememo
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentIndependentPrintsTest.php
 */
class FilamentIndependentPrintsTest extends TestCase
{
    use InsertsLegacyRows;

    /** 15 digits (the FAF self-check) and the buyer of the received e-invoice fixture. */
    private const SHOP_TRN = '100123456700003';

    private User $admin;

    private int $branch;

    private int $invoice;

    /** @var list<string> backup files made by the test */
    private array $backups = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        DB::table('tbl_config')->where('id', 1)->update(['trn' => self::SHOP_TRN, 'company_name_ar' => 'شركة', 'vat_rate' => 5, 'emirate' => 'DXB', 'closing_date' => null,
            'einvoice_start_date' => '2026-10-01', 'einvoice_taxpayer_id' => '', 'einvoice_grant_id' => '', 'einvoice_inbound_cursor' => null, 'einvoice_inbound_last_sync' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        config(['einvoice.provider' => 'sample']);
        ProviderFactory::swap(null);
        Storage::fake('local');
        $this->refreshCaches();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        // a Fix invoice of 1,000 + 50 VAT to a customer of a Dubai branch (FtaDebitNoteTest)
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_branch')->where('id', $this->branch)->update(['emirate' => 'DXB']);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $customer = $this->row('tbl_party', ['party_name' => 'FIP Customer', 'type' => 1, 'contact_number' => '0520', 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE', 'trn' => '100111222300003', 'vat_registered' => 1]);
        $this->invoice = (int) DB::table('tbl_invoice_number')->value('branch_'.$this->branch);
        DB::table('tbl_invoice_number')->update(['branch_'.$this->branch => $this->invoice + 1]);
        $this->row('tbl_invoice', ['id' => $this->invoice, 'invoicetype' => 2, 'invoicetax' => 1, 'date' => '2034-04-05', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->branch, 'memo' => 'old memo']);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'description' => 'Ring', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => $this->branch]);
        ClosingDate::instance()->refreshFiled();
    }

    protected function tearDown(): void
    {
        $service = app(BackupService::class);
        foreach (DB::table('tbl_backup_file')->get() as $b) {
            if (in_array($b->file, $this->backups, true) && is_file($path = $service->path($b))) {
                @chmod($path, 0640);
                @unlink($path);
            }
        }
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

    /** A signed-in user of a role that may open only these legacy pages ("dailyreport.php,auditlog.php"). */
    private function userWith(string $allowedurls): User
    {
        $role = $this->row('tbl_role', ['name' => 'FIP role '.uniqid(), 'allowedurls' => $allowedurls]);
        $id = $this->row('tbl_user', ['username' => 'fip'.uniqid(), 'useremail' => uniqid('fip').'@example.test', 'password' => bcrypt('x'), 'branch' => $this->branch, 'role' => $role,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]);
        LegacyAccess::flush();

        return User::where('userid', $id)->firstOrFail();
    }

    private function debitNote(): int
    {
        return DebitNote::create($this->invoice, ['date' => '2034-04-20', 'reason' => 'Price agreed after delivery', 'lines' => [
            ['description' => 'Price difference', 'amount' => 500, 'taxable' => true],
        ]], (int) $this->admin->userid);
    }

    // ---- prints ---------------------------------------------------------------------------------

    public function test_the_tax_debit_note_prints_from_the_panel(): void
    {
        $note = $this->debitNote();

        $this->get(route('admin.print.tax-debit-note', $note))->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('Tax Debit Note')->assertSee('MSDN-'.$note);
        $this->get(route('admin.print.tax-debit-note', $this->invoice))->assertNotFound();
        $this->get('/debitnoteprint?id='.$note)->assertOk()->assertSee('MSDN-'.$note); // Classic as before

        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.print.tax-debit-note', $note))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(ViewInvoice::class, ['record' => $note])
            ->assertActionHasUrl('print', route('admin.print.tax-debit-note', $note));
    }

    public function test_the_corporate_tax_prints_from_the_panel(): void
    {
        $this->get(route('admin.print.corporate-tax', ['year' => 2034]))->assertOk()->assertSee('Corporate Tax FY 2034', false);
        $this->get('/corporatetaxprint?year=2034')->assertOk()->assertSee('Corporate Tax FY 2034', false);

        $this->actingAs($this->userWith('vatreport.php'))->get(route('admin.print.corporate-tax'))->assertOk();
        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.print.corporate-tax'))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(CorporateTax::class)->set('year', 2034)
            ->assertActionHasUrl('print', route('admin.print.corporate-tax', ['year' => 2034]));
    }

    public function test_the_manual_and_the_auditor_guide_print_from_the_panel(): void
    {
        $this->get(route('admin.print.help'))->assertOk()->assertSee('Voiding a document')->assertSee('Users and passwords');
        $this->get(route('admin.print.auditor-guide'))->assertOk()->assertSee('VAT return box mapping');

        $clerk = $this->userWith('dailyreport.php');
        $this->actingAs($clerk)->get(route('admin.print.help'))->assertOk();
        $this->actingAs($clerk)->get(route('admin.print.auditor-guide'))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(Help::class)
            ->assertActionHasUrl('print', route('admin.print.help'))
            ->assertActionHasUrl('auditor', route('admin.print.auditor-guide'));
    }

    // ---- downloads ------------------------------------------------------------------------------

    public function test_the_audit_logs_download_as_csv_for_administrators_only(): void
    {
        $query = ['period' => 'custom', 'from' => '2034-04-01', 'to' => '2034-04-30'];
        $audit = $this->get(route('admin.download.audit-log', $query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('audit-log_2034-04-01_2034-04-30.csv', (string) $audit->headers->get('Content-Disposition'));
        $system = $this->get(route('admin.download.system-audit-log', $query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('system-audit-log_2034-04-01_2034-04-30.csv', (string) $system->headers->get('Content-Disposition'));
        // the same file as the Classic export
        $this->assertSame($audit->getContent(), $this->get('/auditlog?'.http_build_query($query + ['export' => 'csv']))->getContent());

        // a role that opens the pages is still not an administrator; a role without them is refused at the door
        $viewer = $this->userWith('auditlog.php,systemauditlog.php');
        $this->actingAs($viewer)->get(route('admin.download.audit-log'))->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.download.system-audit-log'))->assertForbidden();
        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.download.audit-log'))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        $url = (string) Livewire::test(AuditLog::class)->instance()->getAction('csv')->getUrl();
        $this->assertStringStartsWith(route('admin.download.audit-log'), $url);
        $url = (string) Livewire::test(SystemAuditLog::class)->instance()->getAction('csv')->getUrl();
        $this->assertStringStartsWith(route('admin.download.system-audit-log'), $url);
    }

    public function test_the_vat_return_file_downloads_from_the_panel(): void
    {
        $xlsx = $this->get(route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0, 'format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', (string) $xlsx->headers->get('Content-Disposition'));
        $xml = $this->get(route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0, 'format' => 'xml']))->assertOk();
        $this->assertStringContainsString('xml', (string) $xml->headers->get('Content-Type'));
        $this->get(route('admin.download.vat-return-file', ['year' => 2034, 'format' => 'pdf']))->assertNotFound();

        $this->actingAs($this->userWith('vatreport.php'))->get(route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0]))->assertOk();
        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0]))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(VatReturn::class)->set('year', 2034)->set('period', 0)
            ->assertActionHasUrl('fileXlsx', route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0, 'format' => 'xlsx']))
            ->assertActionHasUrl('fileXml', route('admin.download.vat-return-file', ['year' => 2034, 'period' => 0, 'format' => 'xml']));
    }

    public function test_the_fta_audit_file_downloads_from_the_panel_and_is_kept(): void
    {
        $query = ['fromdate' => '2041-01-01', 'todate' => '2041-01-31'];
        $response = $this->get(route('admin.download.fta-audit-file', $query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('FAF_'.self::SHOP_TRN.'_2041-01-01_2041-01-31.csv', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(hash('sha256', $response->getContent()), $response->headers->get('X-Content-SHA256'));
        $this->assertCount(2, Storage::disk('local')->files('faf'), 'the file and its .sha256, as the Classic download keeps them');

        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.download.fta-audit-file', $query))->assertForbidden();

        // a file failing its self-check is not given out, and raises the system alert
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '12345']);
        app(SiteConfig::class)->refresh();
        $this->actingAs($this->admin)->from('/admin/fta-audit-file')->get(route('admin.download.fta-audit-file', $query))->assertRedirect('/admin/fta-audit-file');
        DB::table('tbl_config')->where('id', 1)->update(['trn' => self::SHOP_TRN]);
        app(SiteConfig::class)->refresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(FtaAuditFile::class)->set('fromdate', '2041-01-01')->set('todate', '2041-01-31')
            ->assertActionHasUrl('download', route('admin.download.fta-audit-file', $query));
    }

    public function test_a_received_e_invoice_xml_downloads_from_the_panel(): void
    {
        $id = (new InboundSync)->importXml((string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/invoice.xml')), (int) $this->admin->userid, 'invoice.xml')['id'];

        $response = $this->get(route('admin.download.received-e-invoice', $id))->assertOk()->assertHeader('Content-Type', 'application/xml');
        $this->assertStringContainsString('AN-INV-2026-0142.xml', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame($response->getContent(), $this->get('/einvoicereceivedxml?id='.$id)->getContent());
        $this->from('/admin')->get(route('admin.download.received-e-invoice', 999999999))->assertRedirect('/admin');

        $this->actingAs($this->userWith('vatreport.php'))->get(route('admin.download.received-e-invoice', $id))->assertOk();
        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.download.received-e-invoice', $id))->assertForbidden();

        $this->assertStringContainsString("route('admin.download.received-e-invoice'", (string) file_get_contents(app_path('Filament/Pages/Reports/ReceivedEInvoices.php')));
        $this->assertStringContainsString("route('admin.download.received-e-invoice'", (string) file_get_contents(resource_path('views/filament/pages/reports/received-e-invoice-detail.blade.php')));
    }

    public function test_a_backup_downloads_from_the_panel(): void
    {
        $b = app(BackupService::class)->create('manual', (int) $this->admin->userid);
        $this->backups[] = $b->file;

        $this->get(route('admin.download.backup', ['id' => $b->id]))->assertOk()->assertDownload($b->file)->assertHeader('Content-Type', 'application/octet-stream');
        $this->get(route('admin.download.backup', ['id' => 999999999]))->assertNotFound();
        $this->actingAs($this->userWith('dailyreport.php'))->get(route('admin.download.backup', ['id' => $b->id]))->assertForbidden();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(BackupSettings::class)
            ->assertActionHasUrl('download', route('admin.download.backup'))
            ->assertSee(route('admin.download.backup', ['id' => $b->id]), false);
    }

    // ---- background calls -----------------------------------------------------------------------

    public function test_the_edit_conflict_heartbeat_runs_on_the_panel_endpoint(): void
    {
        $token = 'invoice:'.$this->invoice.':'.time().':x';

        $claim = $this->post(route('admin.ajax.ajaxeditpresence'), ['token' => $token])->assertOk()->json();
        $this->assertFalse($claim['locked']);
        $this->assertNotEmpty($claim['claim']);
        $this->post(route('admin.ajax.ajaxeditpresence'), ['token' => $token, 'touch' => 1, 'claim' => $claim['claim']])->assertOk()->assertJson(['alive' => true]);
        $this->post(route('admin.ajax.ajaxeditpresence'), ['token' => $token, 'leave' => 1, 'claim' => $claim['claim']])->assertOk()->assertJson(['claim' => null]);
        $this->assertFalse(DB::table('tbl_edit_presence')->where(['doc' => 'invoice', 'doc_id' => $this->invoice])->exists());
        $this->post(route('admin.ajax.ajaxeditpresence'), ['token' => 'nonsense'])->assertOk()->assertJson(['locked' => false, 'claim' => null]);
        $this->post('/ajax/ajaxeditpresence', ['token' => 'nonsense'])->assertOk()->assertJson(['locked' => false]); // Classic as before

        // the panel edit pages post to it
        foreach (['Filament/Support/EditGuardField.php', 'Filament/Support/GuardsEditConflict.php'] as $file) {
            $source = (string) file_get_contents(app_path($file));
            $this->assertStringContainsString("route('admin.ajax.ajaxeditpresence')", $source);
            $this->assertStringNotContainsString("url('/ajax/ajaxeditpresence')", $source);
        }

        auth()->guard()->logout();
        $this->post(route('admin.ajax.ajaxeditpresence'), ['token' => $token])->assertRedirect();
    }

    public function test_the_topbar_rate_bar_posts_to_the_panel_endpoints(): void
    {
        $this->post(route('admin.ajax.ajaxupdatekaratrate'), ['karat' => '18', 'qval' => '1,372.50'])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1372.5, (float) MetalRates::all()['18']);
        $this->post(route('admin.ajax.ajaxupdatekaratrate'), ['karat' => 'NOPE', 'qval' => '1'])->assertStatus(422);

        $this->post(route('admin.ajax.ajaxupdateactualmetalrate'), ['qval' => '2,345.6'])->assertOk();
        $this->assertSame(2345.6, (float) DB::table('tbl_config')->where('id', 1)->value('actual_metal_rate'));

        Http::fake(['*' => Http::response('down', 503)]);
        $this->post(route('admin.ajax.ajaxsynckaratrates'))->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(1372.5, (float) MetalRates::all()['18'], 'an unavailable feed changes nothing');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        // @js(): a single-quoted JS string with escaped slashes
        $bar = view('filament.metal-rates')->render();
        $this->assertStringContainsString(str_replace('/', '\/', url('/admin/ajax'))."'", $bar);
        $this->assertStringNotContainsString(str_replace('/', '\/', url('/ajax'))."'", $bar);
    }

    public function test_the_memo_box_saves_through_the_endpoint_of_its_ui(): void
    {
        $this->post(route('admin.ajax.ajaxupdateinvoicememo'), ['id' => $this->invoice, 'memo' => 'panel memo'])->assertOk();
        $this->assertSame('panel memo', DB::table('tbl_invoice')->where('id', $this->invoice)->value('memo'));
        $this->post('/ajax/ajaxupdateinvoicememo', ['id' => $this->invoice, 'memo' => 'classic memo'])->assertOk();
        $this->assertSame('classic memo', DB::table('tbl_invoice')->where('id', $this->invoice)->value('memo'));

        $panel = json_encode(route('admin.ajax.ajaxupdateinvoicememo'));
        $classic = json_encode(url('/ajax/ajaxupdateinvoicememo'));
        $this->get('/admin/print/invoice/'.$this->invoice)->assertOk()->assertSee($panel, false)->assertDontSee($classic, false);
        $this->get('/invoice?id='.$this->invoice)->assertOk()->assertSee($classic, false)->assertDontSee($panel, false);
    }
}
