<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The Filament sidebar's sections (AdminPanelProvider::SECTIONS): the classic sidebar's section
 * headers drawn above Filament's navigation groups.
 *
 * The server side is pinned down here: every group of a section is tagged with it and folds through the
 * Alpine store, the everyday groups are not, and a role sees only the groups it may open (so the
 * script never draws a heading above nothing). The headings themselves and the accordion live in
 * public/assets/js/ej-sidebar-sections.js.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FilamentSidebarSectionsTest.php
 */
class FilamentSidebarSectionsTest extends TestCase
{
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

    public function test_the_sections_match_the_classic_sidebar_sections(): void
    {
        $this->assertSame(
            ['sales', 'purchasing', 'inventory', 'position', 'parties', 'accounting', 'reports', 'admin'],
            array_keys(AdminPanelProvider::SECTIONS),
        );
    }

    public function test_every_group_sits_under_one_section_or_above_them_all(): void
    {
        $sectioned = array_merge(...array_map(fn (array $s) => $s['groups'], array_values(AdminPanelProvider::SECTIONS)));

        $this->assertSame(array_values(array_unique($sectioned)), $sectioned, 'a group sits in two sections');
        $this->assertSame([...AdminPanelProvider::EVERYDAY_GROUPS, ...$sectioned], AdminPanelProvider::GROUPS);
    }

    public function test_an_admin_sees_the_groups_tagged_with_their_section_in_order(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        $previous = -1;

        foreach (array_keys(AdminPanelProvider::SECTIONS) as $key) {
            $at = strpos($html, 'data-ej-section="'.$key.'"');

            $this->assertNotFalse($at, $key.' has no group in the sidebar');
            $this->assertGreaterThan($previous, $at, $key.' is out of order');

            $previous = $at;
        }

        $this->assertStringContainsString('data-ej-section-label="Parties &amp; Settlements"', $html);
    }

    public function test_a_sectioned_group_folds_with_its_section_but_not_in_the_rail(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        $this->assertMatchesRegularExpression(
            '/<li[^>]*data-group-label="Metal Sales"[^>]*>/',
            $html,
        );

        preg_match('/<li[^>]*data-group-label="Metal Sales"[^>]*>/', $html, $tag);

        $this->assertStringContainsString('data-ej-section="sales"', $tag[0]);
        $this->assertStringContainsString("x-bind:data-ej-folded=\"\$store.ejNavSections.isOpen('sales') ? false : true\"", $tag[0]);
        $this->assertStringNotContainsString('x-show', $tag[0], 'an x-show here waits on the x-collapse of the item list');
    }

    public function test_the_everyday_groups_are_not_in_a_section(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        preg_match('/<li[^>]*data-group-label="Search"[^>]*>/', $html, $tag);

        $this->assertNotEmpty($tag, 'the Search group is missing');
        $this->assertStringNotContainsString('data-ej-section', $tag[0]);
    }

    public function test_the_page_loads_the_sections_script(): void
    {
        $html = $this->actingAs($this->admin())->get('/admin/daily-report')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<script src="[^"]*/assets/js/ej-sidebar-sections\.js\?v=\d+"></script>#', $html);
    }

    /** The menu search sits at the top of the sidebar nav, before the first group, bound to the store. */
    public function test_the_menu_search_sits_above_the_sidebar_links(): void
    {
        $html = $this->actingAs($this->admin())->get('/admin/daily-report')->assertOk()->getContent();

        $nav = strpos($html, 'class="fi-sidebar-nav"');
        $search = strpos($html, 'id="ej-nav-search-input"');
        $groups = strpos($html, '<ul class="fi-sidebar-nav-groups"');

        $this->assertNotFalse($search, 'the menu search is missing');
        $this->assertGreaterThan($nav, $search, 'the menu search is outside the sidebar nav');
        $this->assertLessThan($groups, $search, 'the menu search is below the links');
        $this->assertStringContainsString('x-model="$store.ejNavSections.query"', $html);
        $this->assertSame(1, substr_count($html, 'id="ej-nav-search-input"'));
    }

    /** A section the role may open nothing under has no group, so the script draws no heading for it. */
    public function test_a_role_sees_only_the_sections_it_may_open_something_under(): void
    {
        $html = $this->sidebarOf($this->restrictedTo('viewinvoices.php,viewsalesreturns.php'), '/admin/invoices');

        $this->assertStringContainsString('data-ej-section="sales"', $html);

        foreach (['purchasing', 'inventory', 'position', 'accounting', 'admin'] as $hidden) {
            $this->assertStringNotContainsString('data-ej-section="'.$hidden.'"', $html, $hidden.' would be an empty heading');
        }
    }

    private function admin(): User
    {
        return User::where('role', Role::ADMIN)->firstOrFail();
    }

    /** A role that may open just these legacy pages, and a user wearing it. */
    private function restrictedTo(string $allowedurls): User
    {
        $role = Role::create(['name' => 'Sidebar sections test role', 'allowedurls' => $allowedurls]);

        return User::create([
            'username' => 'sidebar.sections.test',
            'useremail' => 'sidebar.sections.test@example.com',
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

    /** The Filament sidebar's group list as the given user is served it. */
    private function sidebarOf(User $user, string $page): string
    {
        $html = $this->actingAs($user)->get($page)->assertOk()->getContent();

        $start = strpos($html, '<ul class="fi-sidebar-nav-groups"');
        $this->assertNotFalse($start, 'the sidebar groups are missing');

        return substr($html, $start, strpos($html, '</nav>', $start) - $start);
    }
}
