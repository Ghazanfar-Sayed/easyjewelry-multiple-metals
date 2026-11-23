<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The panel's navigation, laid out in the centers (AdminPanelProvider::CENTERS): the groups come in the
 * centers' order, every item sits in a center or is one of the few top-level items, and a role sees
 * only the centers it may open a page in.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PanelCentersTest.php
 */
class PanelCentersTest extends TestCase
{
    /** The only items outside the centers and the Branches group (tests/Feature/PanelTopLevelOrderTest.php). */
    private const TOP_LEVEL = ['Home', 'Daily Report', 'Audit Log', 'System Audit Log', 'System Alerts', 'Help'];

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

    public function test_the_panel_groups_come_in_the_order_of_the_centers(): void
    {
        $groups = array_values(array_filter(array_map(
            fn (NavigationGroup $group) => $group->getLabel(),
            $this->navigationOf($this->admin()),
        )));

        $this->assertSame([AdminPanelProvider::BRANCHES_GROUP, ...AdminPanelProvider::GROUPS], $groups, 'the Branches group first, then the centers');

        $centers = array_values(array_unique(array_map(fn (string $g) => AdminPanelProvider::centerOf($g), array_slice($groups, 1))));
        $this->assertSame(array_keys(AdminPanelProvider::CENTERS), $centers, 'the groups of a center are not together');
    }

    public function test_every_item_sits_in_a_center_or_at_the_top_level(): void
    {
        $branches = DB::table('tbl_branch')->orderBy('id')->pluck('name')->all();
        $count = 0;

        foreach ($this->navigationOf($this->admin()) as $group) {
            if ($group->getLabel() === AdminPanelProvider::BRANCHES_GROUP) {
                $this->assertSame($branches, collect($group->getItems())->map(fn ($item) => $item->getLabel())->values()->all(), 'the Branches group lists every branch in id order');

                continue;
            }

            foreach ($group->getItems() as $item) {
                $count++;

                if ($group->getLabel() === null) {
                    $this->assertContains($item->getLabel(), self::TOP_LEVEL, $item->getLabel().' sits outside every center');

                    continue;
                }

                $this->assertNotNull(AdminPanelProvider::centerOf($group->getLabel()), $item->getLabel().' is in '.$group->getLabel().', outside every center');
            }
        }

        $this->assertGreaterThan(100, $count, 'the admin sees every page');
    }

    /** A role with a few pages sees the centers holding them, and no heading above nothing. */
    public function test_a_role_with_a_few_permissions_sees_only_the_centers_it_can_use(): void
    {
        // (vatreport.php would bring the Report Center too: the Sales Report's VAT tabs open with it)
        $user = $this->restrictedTo('viewinvoices.php,viewbills.php,viewpositions.php');

        $centers = [];
        $seen = [];
        foreach ($this->navigationOf($user) as $group) {
            $items = collect($group->getItems());
            if ($group->getLabel() !== null && $items->isNotEmpty()) {
                $centers[] = AdminPanelProvider::centerOf($group->getLabel());
                $seen[] = $group->getLabel().': '.$items->map(fn ($item) => $item->getLabel())->implode(', ');
            }
        }

        $this->assertSame(['customers', 'suppliers', 'metal'], array_values(array_unique($centers)), implode("\n", $seen));
    }

    /** @return array<NavigationGroup> the panel navigation as the given user is shown it */
    private function navigationOf(User $user): array
    {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        return Filament::getNavigation();
    }

    private function admin(): User
    {
        return User::query()->where('role', Role::ADMIN)->where('branch', 0)->where('deleted', 0)->firstOrFail();
    }

    /** A role that may open just these legacy pages, and a user wearing it. */
    private function restrictedTo(string $allowedurls): User
    {
        $role = Role::create(['name' => 'Panel centers test role', 'allowedurls' => $allowedurls]);

        return User::create([
            'username' => 'panel.centers.test',
            'useremail' => 'panel.centers.test@example.com',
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
}
