<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The Filament sidebar's centers (AdminPanelProvider::CENTERS): the classic sidebar's center headers
 * (Customer Center, Supplier Center, ...) drawn above Filament's navigation groups.
 *
 * The server side is pinned down here: every group sits in one center, is tagged with it and folds
 * through the Alpine store, each center's icon is on the page for its heading, and a role sees only the
 * groups it may open (so the script never draws a heading above nothing). The headings themselves and
 * the accordion live in public/assets/js/ej-sidebar-sections.js; tests/Feature/PanelCentersTest.php
 * checks the panel's navigation itself.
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

    public function test_the_centers_match_the_classic_sidebar_centers(): void
    {
        $this->assertSame(
            ['customers', 'suppliers', 'inventory', 'metal', 'accounts', 'reports', 'vat', 'admin'],
            array_keys(AdminPanelProvider::CENTERS),
        );
        $this->assertSame(
            ['Customer Center', 'Supplier Center', 'Inventory Center', 'Metal Center', 'Account Center', 'Report Center', 'VAT Center', 'Admin Center'],
            array_column(AdminPanelProvider::CENTERS, 'label'),
        );
    }

    public function test_every_group_sits_in_one_center_and_has_an_icon(): void
    {
        $grouped = array_merge(...array_map(fn (array $c) => $c['groups'], array_values(AdminPanelProvider::CENTERS)));

        $this->assertSame(array_values(array_unique($grouped)), $grouped, 'a group sits in two centers');
        $this->assertSame($grouped, AdminPanelProvider::GROUPS);

        foreach (AdminPanelProvider::GROUPS as $group) {
            $this->assertArrayHasKey($group, AdminPanelProvider::GROUP_ICONS, $group.' has no icon');
            $this->assertNotNull(AdminPanelProvider::centerOf($group));
        }
        $this->assertArrayHasKey(AdminPanelProvider::BRANCHES_GROUP, AdminPanelProvider::GROUP_ICONS, 'the Branches group has no icon');
        $this->assertNull(AdminPanelProvider::centerOf(AdminPanelProvider::BRANCHES_GROUP), 'the Branches group belongs to no center');
        $this->assertSame([], array_values(array_diff(array_keys(AdminPanelProvider::GROUP_ICONS), [AdminPanelProvider::BRANCHES_GROUP, ...AdminPanelProvider::GROUPS])), 'an icon of a group that is gone');
    }

    public function test_an_admin_sees_the_groups_tagged_with_their_center_in_order(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        $previous = -1;

        foreach (array_keys(AdminPanelProvider::CENTERS) as $key) {
            $at = strpos($html, 'data-ej-section="'.$key.'"');

            $this->assertNotFalse($at, $key.' has no group in the sidebar');
            $this->assertGreaterThan($previous, $at, $key.' is out of order');

            $previous = $at;
        }

        $this->assertStringContainsString('data-ej-section-label="Customer Center"', $html);
    }

    public function test_a_group_folds_with_its_center_but_not_in_the_rail(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        $this->assertMatchesRegularExpression(
            '/<li[^>]*data-group-label="Metal Sales"[^>]*>/',
            $html,
        );

        preg_match('/<li[^>]*data-group-label="Metal Sales"[^>]*>/', $html, $tag);

        $this->assertStringContainsString('data-ej-section="customers"', $tag[0]);
        $this->assertStringContainsString("x-bind:data-ej-folded=\"\$store.ejNavSections.isOpen('customers') ? false : true\"", $tag[0]);
        $this->assertStringNotContainsString('x-show', $tag[0], 'an x-show here waits on the x-collapse of the item list');
    }

    /** Every group on the page is tagged with a center, except the Branches group above them all: nothing is left between them. */
    public function test_every_group_on_the_page_is_in_a_center(): void
    {
        $html = $this->sidebarOf($this->admin(), '/admin/daily-report');

        preg_match_all('/<li[^>]*data-group-label="([^"]+)"[^>]*>/', $html, $tags);

        $this->assertNotEmpty($tags[0]);
        $this->assertSame(AdminPanelProvider::BRANCHES_GROUP, html_entity_decode($tags[1][0]), 'the Branches group comes first, above the centers');
        $this->assertStringNotContainsString('data-ej-section="', $tags[0][0], 'the Branches group never folds with a center');
        foreach (array_slice($tags[0], 1, null, true) as $i => $tag) {
            $this->assertStringContainsString('data-ej-section="', $tag, html_entity_decode($tags[1][$i]).' is outside every center');
        }
    }

    /** The heading of each center carries its icon: one per center, rendered server side. */
    public function test_the_page_carries_the_icon_of_each_center(): void
    {
        $html = $this->actingAs($this->admin())->get('/admin/daily-report')->assertOk()->getContent();

        $start = strpos($html, '<template id="ej-center-icons">');
        $this->assertNotFalse($start, 'the center icons are missing');
        $icons = substr($html, $start, strpos($html, '</template>', $start) - $start);

        foreach (array_keys(AdminPanelProvider::CENTERS) as $key) {
            $this->assertMatchesRegularExpression('/data-ej-center-icon="'.$key.'"[^>]*>\s*<svg/', $icons, $key.' has no icon');
        }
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

    /** A center the role may open nothing under has no group, so the script draws no heading for it. */
    public function test_a_role_sees_only_the_centers_it_may_open_something_under(): void
    {
        $html = $this->sidebarOf($this->restrictedTo('viewinvoices.php,viewsalesreturns.php'), '/admin/invoices');

        $this->assertStringContainsString('data-ej-section="customers"', $html);

        foreach (['suppliers', 'inventory', 'metal', 'accounts', 'reports', 'vat', 'admin'] as $hidden) {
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
