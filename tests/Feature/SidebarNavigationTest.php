<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The classic sidebar's information architecture (resources/views/layouts/app.blade.php).
 *
 * The menu is laid out under the center of the business a page belongs to, QuickBooks style —
 * Customer, Supplier, Inventory, Metal, Account, Report, VAT and Admin Center, the same centers as
 * the panel sidebar (AdminPanelProvider::CENTERS) — and the rules that keep it honest are pinned
 * down here: the centers keep their order, each page sits in its own center, and a heading never
 * stands on its own above pages the role may not open.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SidebarNavigationTest.php
 */
class SidebarNavigationTest extends TestCase
{
    /** The center headers, in the order the sidebar lays them out: key => label. */
    private const SECTIONS = [
        'customers' => 'Customer Center',
        'suppliers' => 'Supplier Center',
        'inventory' => 'Inventory Center',
        'metal' => 'Metal Center',
        'accounts' => 'Account Center',
        'reports' => 'Report Center',
        'vat' => 'VAT Center',
        'admin' => 'Admin Center',
    ];

    /** One page of each center (and of the groups that moved), with the center it must sit in. */
    private const PAGES = [
        '/viewinvoices' => 'customers',
        '/viewschemes' => 'customers',
        '/viewloans' => 'customers',
        '/viewparties' => 'customers',
        '/viewreminders' => 'customers',
        '/viewbills' => 'suppliers',
        '/viewpurchasereturns' => 'suppliers',
        '/viewtransfersmt' => 'inventory',
        '/viewstocktakings' => 'inventory',
        '/viewitems' => 'inventory',
        '/barcodehistory' => 'inventory',
        '/viewtransactionsm' => 'metal',
        '/viewfixings' => 'metal',
        '/viewexchangesem' => 'metal',
        '/viewpositions' => 'metal',
        '/viewtransactionsc' => 'accounts',
        '/viewexpenses' => 'accounts',
        '/chartofaccounts' => 'accounts',
        '/partyopenings' => 'accounts',
        '/tradingprofitandloss' => 'reports',
        '/stockledger' => 'reports',
        '/partybalances' => 'reports',
        '/transactionsearch' => 'reports',
        '/reportschedules' => 'reports',
        '/vatreturn' => 'vat',
        '/viewvatcodes' => 'vat',
        '/vatreport' => 'vat',
        '/viewusers' => 'admin',
        '/generalset' => 'admin',
        '/aiassistant' => 'admin',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_an_admin_sees_every_center_in_order(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $previous = -1;

        foreach (self::SECTIONS as $key => $label) {
            $at = strpos($html, $this->header($key));

            $this->assertNotFalse($at, $label.' is missing from the sidebar');
            $this->assertGreaterThan($previous, $at, $label.' is out of order');
            $this->assertStringContainsString($label, substr($html, $at, 320));
            $this->assertStringContainsString('ej-center-icon', substr($html, $at, 320), $label.' has no icon');

            $previous = $at;
        }

        // nothing but the centers: no heading of the old sections is left
        $this->assertSame(count(self::SECTIONS), substr_count($html, '<li class="nav-header ej-sidebar-section"'));
    }

    /** Both UIs share the centers: names, icons and order come from AdminPanelProvider::CENTERS. */
    public function test_the_centers_are_the_panel_centers(): void
    {
        $this->assertSame(array_keys(self::SECTIONS), array_keys(AdminPanelProvider::CENTERS));
        $this->assertSame(array_values(self::SECTIONS), array_column(AdminPanelProvider::CENTERS, 'label'));

        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        foreach (AdminPanelProvider::CENTERS as $key => $center) {
            $header = substr($html, (int) strpos($html, $this->header($key)), 320);
            $this->assertStringContainsString('fas '.$center['fa'].' ej-center-icon', $header, $key);
        }
    }

    /** Every page sits under the header of its own center, before the next one. */
    public function test_each_page_sits_in_its_center(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');
        $keys = array_keys(self::SECTIONS);

        foreach (self::PAGES as $page => $center) {
            $at = strpos($html, 'href="'.url($page).'"');
            $next = $keys[array_search($center, $keys, true) + 1] ?? null;

            $this->assertNotFalse($at, $page.' is missing from the sidebar');
            $this->assertGreaterThan(strpos($html, $this->header($center)), $at, $page.' is not in '.$center);
            if ($next !== null) {
                $this->assertLessThan(strpos($html, $this->header($next)), $at, $page.' is not in '.$center);
            }
        }

        // the chart of accounts is listed once, with the accounts; the daily report once, at the top
        $this->assertSame(1, substr_count($html, 'href="'.url('/chartofaccounts').'"'));
        $this->assertSame(1, substr_count($html, 'href="'.url('/dailyreport').'"'));
        $this->assertLessThan(strpos($html, $this->header('customers')), strpos($html, 'href="'.url('/dailyreport').'"'));
    }

    /** Above the centers: Daily Report, the audit logs and System Alerts, then the branches. */
    public function test_the_top_level_keeps_the_daily_report_audit_logs_and_branches(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');
        $first = strpos($html, $this->header('customers'));

        foreach (['/dailyreport', '/auditlog', '/systemauditlog', '/systemalerts', '/branch?branch='] as $link) {
            $at = strpos($html, url($link));
            $this->assertNotFalse($at, $link.' is missing');
            $this->assertLessThan($first, $at, $link.' moved into a center');
        }
    }

    /** The branches sit in one "Branches" fold-out: closed on other pages, open with the branch marked on its own page. */
    public function test_the_branches_are_one_fold_out_list(): void
    {
        $branches = DB::table('tbl_branch')->orderBy('id')->get(['id', 'name']);
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $start = strpos($html, 'ej-branches');
        $this->assertNotFalse($start, 'the Branches item is missing');
        $item = substr($html, $start, (int) strpos($html, $this->header('customers')) - $start);

        $this->assertStringContainsString('Branches', $item);
        $this->assertStringContainsString('nav-treeview', $item);
        $this->assertStringNotContainsString('menu-open', substr($item, 0, 40), 'closed away from a branch page');
        $previous = -1;
        foreach ($branches as $branch) {
            $at = strpos($item, url('/branch?branch='.$branch->id));
            $this->assertNotFalse($at, $branch->name.' is not in the Branches list');
            $this->assertGreaterThan($previous, $at, $branch->name.' is out of order');
            $previous = $at;
        }
        $this->assertSame(1, substr_count($html, url('/branch?branch='.$branches[0]->id).'"'), 'each branch is listed once');

        $open = $this->sidebarOf($this->admin(), '/branch?branch='.$branches[0]->id);
        $this->assertMatchesRegularExpression('/ej-branches menu-open/', $open, 'open on a branch page');
    }

    /** Every heading folds its own section away, by mouse or from the keyboard. */
    public function test_each_section_header_is_a_control(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        foreach (array_keys(self::SECTIONS) as $key) {
            $header = substr($html, (int) strpos($html, $this->header($key)), 220);

            $this->assertStringContainsString('role="button"', $header);
            $this->assertStringContainsString('tabindex="0"', $header);
            $this->assertStringContainsString('aria-expanded="true"', $header);
        }

        // ... only one center is open at a time, and the choice is remembered between pages under
        // the centers' own key; the key of the old sections is cleared
        $this->assertStringContainsString('function showSection($open)', $html);
        $this->assertStringContainsString('localStorage.setItem(STORE', $html);
        $this->assertStringContainsString("var STORE = 'ej-sidebar-center';", $html);
        $this->assertStringContainsString("localStorage.removeItem('ej-sidebar-section')", $html);
    }

    /**
     * Opening a group closes the one that was open. The sidebar does this itself: AdminLTE marks a
     * group .menu-open only once its slide-down has finished, so its own accordion is wrong for the
     * first 300ms after a click and several groups can end up unfolded at once.
     */
    public function test_the_sidebar_owns_the_group_toggle(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $this->assertStringContainsString("on('click', 'li.nav-item > a.nav-link'", $html);
        $this->assertStringContainsString('event.stopImmediatePropagation();', $html);
        $this->assertStringContainsString("siblings('li.nav-item')", $html);
    }

    /** data-accordion: opening a group folds away the one that was open. */
    public function test_only_one_group_can_be_open_at_a_time(): void
    {
        $this->assertStringContainsString(
            'data-widget="treeview" role="menu" data-accordion="true"',
            $this->sidebarOf($this->admin(), '/dailyreport')
        );
    }

    /**
     * Both sales-fixing reports used to be top-level entries carrying a chevron that opened
     * nothing; they belong with the fixings they report on.
     */
    public function test_the_sales_fixing_reports_sit_under_metal_fixings(): void
    {
        $this->markTestSkipped('Sales Fixing switched off 2026-12-05');

        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $section = strpos($html, $this->header('metal'));
        $next = strpos($html, $this->header('accounts'));

        foreach (['/salesfixings', '/salesfixings3'] as $page) {
            $at = strpos($html, 'href="'.url($page).'"');
            $this->assertNotFalse($at);
            $this->assertGreaterThan($section, $at, $page.' left the Metal Center');
            $this->assertLessThan($next, $at, $page.' left the Metal Center');
        }
    }

    /** The legacy sidebar linked Account Openings beside Party Openings; the reorganised menu had lost it. */
    public function test_account_openings_sits_in_the_account_center(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $at = strpos($html, '/accountopenings"');

        $this->assertNotFalse($at, 'Account Openings is missing from the sidebar');
        $this->assertGreaterThan(strpos($html, $this->header('accounts')), $at);
        $this->assertLessThan(strpos($html, $this->header('reports')), $at);
    }

    public function test_a_role_that_may_open_account_openings_sees_the_link(): void
    {
        $this->assertStringContainsString('/accountopenings"', $this->sidebarOf($this->restrictedTo('accountopenings.php'), '/accountopenings'));
    }

    public function test_a_role_that_may_not_open_account_openings_does_not_see_the_link(): void
    {
        $this->assertStringNotContainsString('/accountopenings"', $this->sidebarOf($this->restrictedTo('viewinvoices.php,viewsalesreturns.php'), '/viewinvoices'));
    }

    /** A heading may never stand on its own above pages the role cannot open. */
    public function test_a_center_hides_when_the_role_may_not_open_anything_under_it(): void
    {
        $html = $this->sidebarOf($this->restrictedTo('viewinvoices.php,viewsalesreturns.php'), '/viewinvoices');

        $this->assertStringContainsString($this->header('customers'), $html);
        $this->assertStringContainsString('View Invoices', $html);

        foreach (['suppliers', 'inventory', 'metal', 'accounts', 'reports', 'vat', 'admin'] as $hidden) {
            $this->assertStringNotContainsString($this->header($hidden), $html, $hidden.' is an empty heading');
        }
    }

    /** A role that may open a few pages sees just the centers they are in. */
    public function test_a_role_sees_only_the_centers_it_can_use(): void
    {
        $html = $this->sidebarOf($this->restrictedTo('viewbills.php,vatreport.php,viewbarcodes.php'), '/viewbills');

        foreach (['suppliers', 'inventory', 'vat'] as $shown) {
            $this->assertStringContainsString($this->header($shown), $html, $shown.' is missing');
        }
        foreach (['customers', 'metal', 'accounts', 'reports', 'admin'] as $hidden) {
            $this->assertStringNotContainsString($this->header($hidden), $html, $hidden.' is an empty heading');
        }
        $this->assertStringContainsString('href="'.url('/barcodehistory').'"', $html);
        $this->assertStringNotContainsString('href="'.url('/viewvatcodes').'"', $html);
    }

    private function header(string $key): string
    {
        return '<li class="nav-header ej-sidebar-section" data-section="'.$key.'"';
    }

    private function admin(): User
    {
        return User::where('role', Role::ADMIN)->firstOrFail();
    }

    /** A role that may open just these legacy pages, and a user wearing it. */
    private function restrictedTo(string $allowedurls): User
    {
        $role = Role::create(['name' => 'Sidebar test role', 'allowedurls' => $allowedurls]);

        return User::create([
            'username' => 'sidebar.test',
            'useremail' => 'sidebar.test@example.com',
            'password' => Hash::make('secret'),
            'role' => $role->id,
            'branch' => 0,
            'deleted' => 0,
            'last_activity' => now(),
            'ipv4' => '',
            'info' => '',
            'notes' => '',
            'color' => '',
            'dppicid' => 0,
        ]);
    }

    /** The <ul> of the sidebar menu as the given user is served it. */
    private function sidebarOf(User $user, string $page): string
    {
        $html = $this->actingAs($user)->get($page)->assertOk()->getContent();

        $start = strpos($html, '<ul class="nav nav-pills nav-sidebar');
        $this->assertNotFalse($start, 'the sidebar menu is missing');

        return substr($html, $start, strpos($html, '</aside>', $start) - $start);
    }
}
