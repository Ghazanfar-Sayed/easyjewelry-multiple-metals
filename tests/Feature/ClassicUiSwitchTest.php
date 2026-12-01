<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClassicUi;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PanelLink;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Settings > General > Classic UI (App\Support\ClassicUi, App\Http\Middleware\ClassicUiSwitch): on by
 * default (Classic works as before); off, a Classic page opened with GET goes to its panel page
 * (config/classic_redirects.php, ?id= filled in), a Classic form post / AJAX call is refused, and home,
 * sign-in and permission redirects go to the panel. Only an administrator sees and saves the setting.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ClassicUiSwitchTest.php
 */
class ClassicUiSwitchTest extends TestCase
{
    private User $admin;

    /** The setting before the test: put back even if something committed the transaction half-way. */
    private ?int $before = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->before = (int) (DB::table('tbl_config')->where('id', 1)->value('classic_ui') ?? 1);
        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->classic(true);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        // a statement that commits implicitly (DDL) must never leave the development site with Classic off
        if ((int) DB::table('tbl_config')->where('id', 1)->value('classic_ui') !== $this->before) {
            DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => $this->before]);
        }
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function classic(bool $on): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => $on ? 1 : 0]);
        app(SiteConfig::class)->refresh();
    }

    public function test_on_by_default_the_classic_pages_work_as_before(): void
    {
        $this->assertTrue(ClassicUi::enabled());
        $this->actingAs($this->admin)->get('/viewbills')->assertOk();
        $this->actingAs($this->admin)->get('/dailyreport')->assertOk();
        $this->assertFalse($this->app->make('request')->is('admin') && PanelLink::isPanel());
    }

    public function test_off_a_classic_page_opens_its_panel_page(): void
    {
        $this->classic(false);
        $this->assertFalse(ClassicUi::enabled());

        $cases = [
            '/viewbills' => '/admin/bills',
            '/viewbill?id=5' => '/admin/bills/5',
            '/viewbill' => '/admin/bills',
            '/editinvoice?id=7' => '/admin/invoices/7/edit',
            '/invoice?id=3' => '/admin/print/invoice/3',
            '/invoice1?id=3' => '/admin/print/invoice/3?layout=1',
            '/metalrevaluation' => '/admin/metal-revaluations/create',
            '/metalrevaluation?id=4' => '/admin/metal-revaluations/4/edit',
            '/partystatement?party=9&fromdate=01/01/2026' => '/admin/reports/party-statement?party=9',
            '/salesreportbymonth' => '/admin/reports/sales?tab=month',
            '/fixinghedgevoucher?source=invoice&id=12' => '/admin/print/hedge-voucher/invoice/12',
            '/viewbills.php' => '/admin/bills',
            '/dailyreport' => '/admin/daily-report',
            '/changepassword' => '/admin/change-password',
            '/updateopening' => '/admin',
        ];
        foreach ($cases as $classic => $panel) {
            $this->actingAs($this->admin)->get($classic)->assertRedirect(url($panel));
        }

        // the panel itself, the AI endpoints and the shared routes stay on
        $this->actingAs($this->admin)->get('/admin/bills')->assertOk();
        foreach (['up', 'ai/chat', 'storage/{path}', 'webhooks/shopifyproduct', 'admin/print/invoice/{id}', 'admin/download/backup'] as $uri) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, $uri);
            $this->assertFalse(ClassicUi::isClassicRoute($route), $uri);
        }
    }

    public function test_off_classic_forms_and_ajax_are_refused_and_guests_go_to_the_panel_login(): void
    {
        $this->classic(false);

        $this->actingAs($this->admin)->post('/ajax/ajaxedit', ['type' => 1])->assertNotFound();
        $this->actingAs($this->admin)->post('/modals/modaladdparty', [])->assertNotFound();

        auth()->logout();
        $this->post('/login', ['username' => 'x', 'password' => 'y'])->assertNotFound();
        $this->get('/')->assertRedirect(url('/admin'));
        $this->get('/admin')->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
        $this->get('/admin/print/invoice/1')->assertRedirect(Filament::getPanel('admin')->getLoginUrl());
    }

    public function test_off_home_and_permission_redirects_go_to_the_panel(): void
    {
        $this->classic(false);
        $this->actingAs($this->admin);

        $this->assertTrue(PanelLink::isPanel());
        $this->assertSame(url('/admin'), PanelLink::home());
        $this->assertSame(url('/admin'), Legacy::homeRedirect()->getTargetUrl());
    }

    public function test_the_classic_ui_menu_item_follows_the_setting(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Classic UI');

        $this->classic(false);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertDontSee('Classic UI');
    }

    public function test_an_administrator_switches_it_in_general_settings(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertSet('data.classic_ui', true)
            ->set('data.classic_ui', false)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(0, (int) DB::table('tbl_config')->where('id', 1)->value('classic_ui'));

        app(SiteConfig::class)->refresh();
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertSet('data.classic_ui', false)
            ->set('data.classic_ui', true)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(1, (int) DB::table('tbl_config')->where('id', 1)->value('classic_ui'));
    }

    public function test_every_redirect_lands_on_a_panel_route(): void
    {
        $patterns = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin') && in_array('GET', $route->methods(), true)) {
                $patterns[] = '#^/'.preg_replace('#\\\\\{\w+\\\\\}#', '[^/]+', preg_quote($route->uri(), '#')).'$#';
            }
        }

        $classicGets = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => ClassicUi::isClassicRoute($r) && in_array('GET', $r->methods(), true))
            ->map(fn ($r) => trim($r->uri(), '/'));

        foreach (config('classic_redirects') as $classic => $target) {
            foreach ((array) $target as $url) {
                $path = explode('?', ClassicUi::fill($url, ['id' => '1', 'source' => 'invoice']), 2)[0];
                $this->assertTrue(collect($patterns)->contains(fn ($p) => preg_match($p, $path) === 1), "$classic -> $url");
            }
        }

        // every Classic page (Pages controllers) has an entry
        $pages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with((string) $r->getActionName(), 'App\\Http\\Controllers\\Pages\\') && in_array('GET', $r->methods(), true))
            ->map(fn ($r) => trim($r->uri(), '/'))->unique()->values();
        $missing = $pages->reject(fn ($uri) => array_key_exists($uri, config('classic_redirects')))->values()->all();
        $this->assertSame([], $missing);
        $this->assertNotEmpty($classicGets);
    }
}
