<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Daily Report date: a date the user picks applies while working, but a fresh load or a
 * browser refresh opens the report on today's date again — in the classic page (/dailyreport)
 * and the Filament page (/admin/daily-report).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/DailyReportDateTest.php
 */
class DailyReportDateTest extends TestCase
{
    private const DATE = '2001-02-03';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->actingAs(User::where('role', 1)->firstOrFail());
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_classic_page_shows_the_picked_date_then_today_on_a_reload(): void
    {
        // the Filter button navigates to ?fromdate=dd/mm/yyyy ...
        $this->get('/dailyreport?fromdate='.date('d/m/Y', strtotime(self::DATE)))
            ->assertOk()
            ->assertSee(date('d/M/Y', strtotime(self::DATE)))
            // ... and the page then drops ?fromdate from the address bar, so a reload has none
            ->assertSee("searchParams.delete('fromdate')", false)
            ->assertSee('history.replaceState', false);

        // the reload: same session, no ?fromdate -> today
        $this->get('/dailyreport')
            ->assertOk()
            ->assertSee(date('d/M/Y'))
            ->assertSee('value="'.date('d/m/Y').'"', false)
            ->assertDontSee(date('d/M/Y', strtotime(self::DATE)));
    }

    public function test_the_panel_page_keeps_the_picked_date_while_working_and_opens_on_today_again(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(DailyReport::class);
        $this->assertSame(date('Y-m-d'), DailyReport::date($page->get('filters')));

        $page->set('filters.fromdate', self::DATE)
            ->assertSee(date('d/M/Y', strtotime(self::DATE)));
        $this->assertSame(self::DATE, DailyReport::date($page->get('filters')));

        // re-rendering (working on the page) keeps the date
        $page->call('$refresh')->assertSee(date('d/M/Y', strtotime(self::DATE)));
        $this->assertSame(self::DATE, DailyReport::date($page->get('filters')));

        // nothing is left in the session for the next load ...
        $this->assertNull(session()->get((new DailyReport)->getFiltersSessionKey()));

        // ... so a new page instance in the same session (a refresh) opens on today
        $fresh = Livewire::test(DailyReport::class)->assertSee(date('d/M/Y'));
        $this->assertSame(date('Y-m-d'), DailyReport::date($fresh->get('filters')));
    }

    public function test_the_panel_page_ignores_a_date_in_the_url(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // a reload of an old address that still carried ?filters[fromdate]=...
        $page = Livewire::withQueryParams(['filters' => ['fromdate' => self::DATE]])
            ->test(DailyReport::class);

        $this->assertSame(date('Y-m-d'), DailyReport::date($page->get('filters')));
    }
}
