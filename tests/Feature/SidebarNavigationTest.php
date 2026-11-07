<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The classic sidebar's information architecture (resources/views/layouts/app.blade.php).
 *
 * The menu is laid out under the section of the business a page belongs to — Sales, Purchasing,
 * Inventory, Metal Position, Parties & Settlements, Accounting, Reports, Administration — and the
 * two rules that keep it honest are pinned down here: the sections keep their order, and a
 * heading never stands on its own above pages the role may not open.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SidebarNavigationTest.php
 */
class SidebarNavigationTest extends TestCase
{
    /** The section headers, in the order the sidebar lays them out: key => label. */
    private const SECTIONS = [
        'sales' => 'Sales',
        'purchasing' => 'Purchasing',
        'inventory' => 'Inventory',
        'position' => 'Metal Position',
        'parties' => 'Parties &amp; Settlements',
        'accounting' => 'Accounting',
        'reports' => 'Reports',
        'admin' => 'Administration',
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

    public function test_an_admin_sees_every_section_in_order(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $previous = -1;

        foreach (self::SECTIONS as $key => $label) {
            $at = strpos($html, $this->header($key));

            $this->assertNotFalse($at, $label.' is missing from the sidebar');
            $this->assertGreaterThan($previous, $at, $label.' is out of order');
            $this->assertStringContainsString($label, substr($html, $at, 220));

            $previous = $at;
        }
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

        // ... only one section is open at a time, and the choice is remembered between pages
        $this->assertStringContainsString('function showSection($open)', $html);
        $this->assertStringContainsString('localStorage.setItem(STORE', $html);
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
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $section = strpos($html, $this->header('position'));
        $next = strpos($html, $this->header('parties'));

        foreach (['/salesfixings', '/salesfixings3'] as $page) {
            $at = strpos($html, 'url(\''.$page.'\')') ?: strpos($html, $page);
            $this->assertNotFalse($at);
            $this->assertGreaterThan($section, $at, $page.' left the Metal Position section');
            $this->assertLessThan($next, $at, $page.' left the Metal Position section');
        }
    }

    /** The legacy sidebar linked Account Openings beside Party Openings; the reorganised menu had lost it. */
    public function test_account_openings_sits_under_accounting(): void
    {
        $html = $this->sidebarOf($this->admin(), '/dailyreport');

        $at = strpos($html, '/accountopenings"');

        $this->assertNotFalse($at, 'Account Openings is missing from the sidebar');
        $this->assertGreaterThan(strpos($html, $this->header('accounting')), $at);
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
    public function test_a_section_hides_when_the_role_may_not_open_anything_under_it(): void
    {
        $html = $this->sidebarOf($this->restrictedTo('viewinvoices.php,viewsalesreturns.php'), '/viewinvoices');

        $this->assertStringContainsString($this->header('sales'), $html);
        $this->assertStringContainsString('View Invoices', $html);

        foreach (['purchasing', 'inventory', 'position', 'accounting', 'reports', 'admin'] as $hidden) {
            $this->assertStringNotContainsString($this->header($hidden), $html, $hidden.' is an empty heading');
        }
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
