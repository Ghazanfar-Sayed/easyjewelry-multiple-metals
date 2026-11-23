<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The "Collapse all" button at the top of both sidebars: it folds every open center and group.
 *
 * Classic (resources/views/layouts/app.blade.php): a button beside the menu search; its script
 * slides every open treeview shut, folds the open center and sets the 'ej-sidebar-all-folded' flag
 * so nothing unfolds by itself on the next page. Filament (resources/views/filament/sidebar-search.blade.php):
 * the same button calls $store.ejNavSections.collapseAll() (public/assets/js/ej-sidebar-sections.js),
 * which folds the groups through Filament's own sidebar store, so they must be collapsible.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SidebarCollapseAllTest.php
 */
class SidebarCollapseAllTest extends TestCase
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

    public function test_the_classic_sidebar_has_the_button_beside_the_search(): void
    {
        $html = $this->actingAs($this->admin())->get('/dailyreport')->assertOk()->getContent();

        $search = strpos($html, 'data-widget="sidebar-search"');
        $button = strpos($html, 'id="ej-collapse-all"');
        $menu = strpos($html, 'id="ej-sidebar-menu"');

        $this->assertNotFalse($button, 'the Collapse all button is missing');
        $this->assertGreaterThan($search, $button, 'the button sits above the search');
        $this->assertLessThan($menu, $button, 'the button is below the menu');

        $tag = substr($html, strrpos(substr($html, 0, $button), '<'), 300);
        $this->assertStringStartsWith('<button type="button"', $tag, 'a real button, so the keyboard reaches it');
        $this->assertStringContainsString('title="Collapse all"', $tag);
        $this->assertStringContainsString('aria-label="Collapse all menu groups"', $tag);
        $this->assertStringContainsString('aria-controls="ej-sidebar-menu"', $tag);

        $this->assertStringContainsString("$('#ej-collapse-all').on('click'", $html);
        $this->assertStringContainsString("var FOLDED = 'ej-sidebar-all-folded';", $html);
    }

    public function test_the_filament_sidebar_has_the_button_beside_the_menu_search(): void
    {
        $html = $this->actingAs($this->admin())->get('/admin/daily-report')->assertOk()->getContent();

        $field = strpos($html, 'id="ej-nav-search-input"');
        $button = strpos($html, 'id="ej-nav-collapse-all"');
        $groups = strpos($html, 'class="fi-sidebar-nav-groups"');

        $this->assertNotFalse($button, 'the Collapse all button is missing');
        $this->assertGreaterThan($field, $button);
        $this->assertLessThan($groups, $button, 'the button is below the links');
        $this->assertSame(1, substr_count($html, 'id="ej-nav-collapse-all"'));

        $tag = substr($html, strrpos(substr($html, 0, $button), '<button'), 600);
        $this->assertStringContainsString('type="button"', $tag);
        $this->assertStringContainsString('x-on:click="$store.ejNavSections.collapseAll()"', $tag);
        $this->assertStringContainsString('aria-label="Collapse all menu groups"', $tag);
        $this->assertStringContainsString("content: 'Collapse all'", $tag);
    }

    public function test_the_filament_groups_fold_through_filaments_own_store(): void
    {
        $this->assertTrue(AdminPanelProvider::navigationGroup(AdminPanelProvider::GROUPS[0])->isCollapsible());

        $script = file_get_contents(public_path('assets/js/ej-sidebar-sections.js'));

        $this->assertStringContainsString('collapseAll: function ()', $script);
        $this->assertStringContainsString('sidebar.collapseGroup(', $script);
        $this->assertStringContainsString("var FOLDED = 'ej-sidebar-all-folded';", $script, 'the same flag as the classic sidebar');
    }

    private function admin(): User
    {
        return User::where('role', Role::ADMIN)->firstOrFail();
    }
}
