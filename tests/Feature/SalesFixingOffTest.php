<?php

namespace Tests\Feature;

use App\Filament\Pages\Fixings\SalesFixings1;
use App\Filament\Pages\Fixings\SalesFixings2;
use App\Filament\Pages\Fixings\SalesFixings3;
use App\Filament\Resources\SoldMetalFixings\SoldMetalFixingResource;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Sales Fixing is switched off (user request, 2026-12-05) by commenting out its routes and entries
 * and making its Filament classes abstract (grep "Sales Fixing switched off 2026-12-05"). Nothing of it
 * may be reachable or offered in either UI until it is brought back.
 */
class SalesFixingOffTest extends TestCase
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

    private function admin(): User
    {
        return User::where('role', Role::ADMIN)->firstOrFail();
    }

    public function test_the_classic_pages_and_popup_are_gone(): void
    {
        $admin = $this->admin();

        foreach (['/salesfixings', '/salesfixings1', '/salesfixing2', '/salesfixings3'] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }

        $this->assertContains($this->actingAs($admin)->post('/modalsalesfixing')->getStatusCode(), [404, 405]);

        foreach (['salesfixings', 'salesfixings1', 'salesfixing2', 'salesfixings3', 'modalsalesfixing'] as $name) {
            $this->assertFalse(Route::has($name), $name.' is still a route');
        }
    }

    public function test_the_filament_resource_and_pages_are_not_registered(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertNotContains(SoldMetalFixingResource::class, $panel->getResources());
        foreach ([SalesFixings1::class, SalesFixings2::class, SalesFixings3::class] as $page) {
            $this->assertNotContains($page, $panel->getPages());
        }

        $admin = $this->admin();
        foreach (['/admin/sold-metal-fixings', '/admin/reports/sales-fixings-1', '/admin/reports/sales-fixings-2', '/admin/reports/sales-fixings-3'] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertDontSee('Sales Fixings')
            ->assertDontSee('sold-metal-fixings', false)
            ->assertDontSee('sales-fixings-', false);
    }

    public function test_the_classic_sidebar_and_home_do_not_offer_it(): void
    {
        $admin = $this->admin();

        foreach (['/home', '/viewfixings'] as $page) {
            $this->actingAs($admin)->get($page)->assertOk()
                ->assertDontSee('Sales Fixings')
                ->assertDontSee('href="'.url('/salesfixings').'"', false)
                ->assertDontSee('href="'.url('/salesfixings3').'"', false)
                ->assertDontSee('id="salesfixingmodal"', false);
        }
    }

    public function test_the_role_form_offers_no_sales_fixing_permission(): void
    {
        $this->assertArrayNotHasKey('sold_metal_fixing', Permissions::RESOURCES);
        $this->assertArrayNotHasKey('modalsalesfixing', Permissions::MODALS);

        foreach (Permissions::resourcePermissions() as $permission) {
            $this->assertStringStartsNotWith('sold_metal_fixing.', $permission);
        }
        foreach ([...Permissions::allPages(), ...array_keys(Permissions::pageOptions())] as $page) {
            $this->assertStringNotContainsStringIgnoringCase('salesfixing', $page);
        }

        $this->assertArrayNotHasKey('salesfixings', config('classic_redirects'));
    }
}
