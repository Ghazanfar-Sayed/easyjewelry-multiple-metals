<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\ChangePassword;
use App\Filament\Pages\BackupSettings;
use App\Filament\Pages\InvoiceTemplates;
use App\Filament\Pages\Reports\FtaAuditFile;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Resources\BillAudits\Tables\BillAuditsTable;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\MetalStocktakings\Pages\CreateMetalStocktaking;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Positions\PositionResource;
use App\Models\Location;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\SystemAlerts;
use App\Support\BalanceCache;
use App\Support\InvoiceTemplateSample;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PanelLink;
use App\Support\PasswordPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The panel (/admin) works without Classic (workstream A: links, redirects, sign-in): report rows,
 * statements and the Trial Balance metal sheet link panel pages, system alerts open the panel's page,
 * the forced password change has a panel page, a guest opening a panel print signs in on the panel,
 * and access denials on a panel request go to /admin. Classic keeps its own URLs (App\Support\PanelLink).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentIndependentLinksTest.php
 */
class FilamentIndependentLinksTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->min('id');
        $this->party = $this->row('tbl_party', ['party_name' => 'Links Party', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** As a Livewire update of a panel page: the admin panel set up, the X-Livewire header sent. */
    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        request()->headers->set('X-Livewire', '1');
    }

    public function test_panel_link_keeps_classic_urls_and_gives_the_panel_its_pages(): void
    {
        // the admin panel set up alone (as the Livewire tests do) is not a panel request
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->assertFalse(PanelLink::isPanel());
        $this->assertSame(url('/editinvoice?id=5'), PanelLink::legacy('editinvoice', 5));
        $this->assertSame(url('/viewpositions'), PanelLink::legacy('viewpositions', null));
        $this->assertSame(url('/'), PanelLink::home());

        $this->panel();
        $this->assertTrue(PanelLink::isPanel());
        $this->assertSame(InvoiceResource::getUrl('edit', ['record' => 5]), PanelLink::legacy('editinvoice', 5));
        $this->assertSame(BillResource::getUrl('edit-wholesale', ['record' => 6]), PanelLink::legacy('editbillwholesale', 6));
        $this->assertSame(OpeningResource::getUrl('view', ['record' => 7]), PanelLink::legacy('viewopening', 7));
        $this->assertSame(PositionResource::getUrl('closed'), PanelLink::legacy('closedpositions', null));
        $this->assertSame(PanelLink::panelUrl(), PanelLink::home());
        // a page the panel has no twin of keeps its own URL
        $this->assertSame(url('/nosuchpage?id=1'), PanelLink::legacy('nosuchpage', 1));
    }

    public function test_the_trial_balance_metal_sheet_links_per_ui(): void
    {
        $row = ['kind' => 'document', 'date' => '2026-01-02', 'type' => 'Sales', 'id' => 42, 'reference' => 'R', 'party_name' => 'P', 'note' => '',
            'physical_in' => null, 'physical_out' => 1.0, 'physical_balance' => -1.0, 'party_in' => null, 'party_out' => null, 'party_balance' => 0.0,
            'link' => ['editinvoice', 42]];
        $zero = ['physical' => 0.0, 'party' => 0.0];
        $ledger = ['label' => 'Gold', 'metal' => Metal::GOLD, 'from' => null, 'to' => '2026-12-31', 'branch' => 'All branches',
            'brought_forward' => $zero, 'brought_forward_balance' => $zero, 'rows' => [$row],
            'totals' => ['physical_in' => 0.0, 'physical_out' => 1.0, 'party_in' => 0.0, 'party_out' => 0.0], 'closing' => $zero,
            'purity_difference' => ['brought_forward' => 0.0, 'brought_forward_balance' => 0.0, 'total' => 0.0, 'closing' => 0.0, 'shown' => false]];
        $render = fn () => view('partials.metal-ledger', ['ledger' => $ledger, 'accuracy' => 3, 'all' => false])->render();

        $this->assertStringContainsString('href="'.e(url('/editinvoice?id=42')).'"', $render());

        $this->panel();
        $this->assertStringContainsString('href="'.e(InvoiceResource::getUrl('edit', ['record' => 42])).'"', $render());
    }

    public function test_party_statement_rows_open_panel_pages_and_a_document_fixing_its_view(): void
    {
        $date = date('Y-m-d');
        $invoice = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'date' => $date, 'invoicetype' => 2]);
        $bill = $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->branch, 'date' => $date, 'billtype' => 2]);
        $fixing = fn (array $link) => $this->row('tbl_fix_metal', $link + ['type' => 1, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'branch' => $this->branch, 'pweight' => 1, 'amount' => 380, 'metal_type_id' => Metal::GOLD, 'date' => $date, 'creator' => (int) $this->admin->userid]);
        $alone = $fixing([]);
        $owned = $fixing(['bill_id' => $bill, 'memo' => 'Bill #'.$bill]);

        $rows = (new ReflectionMethod(PartyStatement::class, 'ledgerRows'))->invoke(null, $this->party, [$date, $date], 31.1035, 2);
        $urls = collect($rows)->mapWithKeys(fn (array $r) => [$r['type'].'#'.$r['doc_id'] => $r['edit_url']]);

        $this->assertSame(InvoiceResource::getUrl('edit', ['record' => $invoice]), $urls['Metal Sales#'.$invoice]);
        $this->assertSame(BillResource::getUrl('edit-wholesale', ['record' => $bill]), $urls['Metal Purchase#'.$bill]);
        $this->assertSame(FixMetalResource::editUrl($alone), $urls['Metal Fixing#'.$alone]);
        $this->assertSame(FixMetalResource::getUrl('view', ['record' => $owned]), $urls['Metal Fixing#'.$owned]);
    }

    public function test_system_alerts_open_the_page_of_the_ui(): void
    {
        $this->assertSame(url('/generalbac'), SystemAlerts::link('/generalbac', false));
        $this->assertNull(SystemAlerts::link(null));

        $this->assertSame(BackupSettings::getUrl(), SystemAlerts::link('/generalbac', true));
        $this->assertSame(VatReturn::getUrl(), SystemAlerts::link('/vatreturn', true));
        $this->assertSame(FtaAuditFile::getUrl(['fromdate' => '2026-01-01', 'todate' => '2026-03-31']),
            SystemAlerts::link('/ftaauditfile?fromdate=2026-01-01&todate=2026-03-31', true));

        // the panel's System Alerts page reads the request's UI
        $this->panel();
        $this->assertSame(BackupSettings::getUrl(), SystemAlerts::link('/generalbac'));
    }

    public function test_header_and_row_actions_point_into_the_panel(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListInvoices::class)->assertActionHasUrl('sales_by_item', SalesReport::getUrl(['tab' => 'item']));

        $location = Location::query()->findOrFail($this->row('tbl_location', ['code' => 'LNK-'.random_int(100, 999)]));
        Livewire::test(ListLocations::class)
            ->removeTableFilter('hidezero')
            ->assertTableActionHasUrl('stocktaking', MetalStocktakingResource::getUrl('create', ['location' => $location->getKey()]), $location);

        // the stocktaking create page starts on that location
        Livewire::withQueryParams(['branch' => $this->branch, 'location' => $location->getKey()])
            ->test(CreateMetalStocktaking::class)
            ->assertSet('data.location', (int) $location->getKey());

        $this->assertSame('/admin/print/invoice/', InvoiceAuditsTable::DOC_URL);
        $this->assertSame('/admin/print/bill/', BillAuditsTable::DOC_URL);
    }

    public function test_the_invoice_template_preview_goes_back_to_its_designer(): void
    {
        $this->assertSame(url('/invoicetemplate?doc=retail'), InvoiceTemplateSample::for('retail')['backUrl']);

        $this->panel();
        $this->assertSame(InvoiceTemplates::getUrl(), InvoiceTemplateSample::for('retail')['backUrl']);
    }

    public function test_a_guest_opening_a_panel_print_signs_in_on_the_panel(): void
    {
        $this->get('/admin/print/invoice/1')->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
        $this->get('/dailyreport')->assertRedirect('/');
    }

    public function test_denials_and_home_go_to_the_panel_on_a_panel_request(): void
    {
        $this->actingAs($this->admin);

        $denied = function (): ?string {
            try {
                validatepermission(1, 2);
            } catch (HttpResponseException $e) {
                return $e->getResponse()->headers->get('Location');
            }

            return null;
        };

        $this->assertSame(url('/'), $denied());
        $this->assertSame(url('/home'), Legacy::homeRedirect()->getTargetUrl());

        $this->panel();
        $this->assertSame(PanelLink::panelUrl(), $denied());
        $this->assertSame(PanelLink::panelUrl(), Legacy::homeRedirect()->getTargetUrl());
    }

    public function test_the_forced_password_change_has_a_panel_page(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['password_min_length' => 8, 'password_complexity' => 1, 'password_history' => 5,
            'password_expiry_days' => 0, 'password_change_first' => 1]);
        app(SiteConfig::class)->refresh();

        $start = 'Given-By-Admin-1!';
        $clerkId = (int) DB::table('tbl_user')->insertGetId(PasswordPolicy::columns($start, true) + [
            'username' => 'linksclerk', 'useremail' => 'linksclerk@example.test', 'branch' => $this->branch, 'role' => 2,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now(),
        ]);
        RateLimiter::clear(PasswordPolicy::throttleKey('linksclerk@example.test'));
        $clerk = User::findOrFail($clerkId);
        $this->assertTrue(PasswordPolicy::mustChange($clerk));

        // Classic sends the user to its own page, the panel to its own (Classic first: a test keeps the
        // panel Filament set up for an /admin request, a real request starts without one)
        $this->actingAs($clerk)->get('/dailyreport')->assertRedirect('/changepassword');
        $this->actingAs($clerk)->get('/admin')->assertRedirect(ChangePassword::getUrl());
        $this->actingAs($clerk)->get(ChangePassword::getUrl())->assertOk()->assertSee('Change your password');

        $this->actingAs($clerk);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // a wrong current password, then a valid change
        Livewire::test(ChangePassword::class)
            ->set('data.current', 'wrong-one')->set('data.password', 'My-Own-Pass-2#')->set('data.confirmation', 'My-Own-Pass-2#')
            ->call('save')->assertNoRedirect();
        $this->assertSame(1, (int) DB::table('tbl_user')->where('userid', $clerkId)->value('must_change_password'));

        Livewire::test(ChangePassword::class)
            ->set('data.current', $start)->set('data.password', 'My-Own-Pass-2#')->set('data.confirmation', 'My-Own-Pass-2#')
            ->call('save')->assertRedirect(Filament::getUrl());

        $row = DB::table('tbl_user')->where('userid', $clerkId)->first();
        $this->assertSame(0, (int) $row->must_change_password);
        $this->assertTrue(Hash::check('My-Own-Pass-2#', (string) $row->password));

        // nothing left to change: the page sends the user home (a fresh session: the test's HTTP session
        // still holds the old password's hash, which the Livewire test request did not share)
        $this->flushSession();
        $this->actingAs(User::findOrFail($clerkId))->get(ChangePassword::getUrl())->assertRedirect(Filament::getUrl());
    }
}
