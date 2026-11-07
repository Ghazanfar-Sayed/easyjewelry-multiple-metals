<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\Vat\VatOnSales;
use App\Filament\Pages\Reports\VatReport;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\VatPeriods;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The VAT quarter of the VAT Report page (App\Support\VatPeriods, tbl_config.vat_period): the
 * period buttons of the VAT Report and of the VAT Reports pages follow it in both UIs.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/VatPeriodsTest.php
 */
class VatPeriodsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        VatPeriods::save(VatPeriods::DEFAULT);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** The default is the legacy page's four quarters, Nov-Dec-Jan starting the year before. */
    public function test_the_default_is_the_legacy_quarters(): void
    {
        $this->assertSame([
            ['Nov-Dec-Jan', '2030-11-01', '2031-01-31'],
            ['Feb-Mar-Apr', '2031-02-01', '2031-04-30'],
            ['May-Jun-Jul', '2031-05-01', '2031-07-31'],
            ['Aug-Sep-Oct', '2031-08-01', '2031-10-31'],
        ], VatPeriods::periods(null, 2031));
    }

    public function test_each_setting_gives_its_periods(): void
    {
        $this->assertSame(
            ['Jan-Feb-Mar', 'Apr-May-Jun', 'Jul-Aug-Sep', 'Oct-Nov-Dec'],
            array_column(VatPeriods::periods(1, 2031), 0)
        );
        $this->assertSame(
            [['Dec-Jan-Feb', '2030-12-01', '2031-02-28'], ['Mar-Apr-May', '2031-03-01', '2031-05-31']],
            array_slice(VatPeriods::periods(3, 2031), 0, 2)
        );
        // a leap year February
        $this->assertSame(['February', '2032-02-01', '2032-02-29'], VatPeriods::periods(VatPeriods::MONTHLY, 2032)[1]);
        $this->assertCount(12, VatPeriods::periods(VatPeriods::MONTHLY, 2031));
    }

    public function test_the_classic_page_saves_the_quarter_and_shows_its_buttons(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/vatreport')->assertOk()->assertSee('>Nov-Dec-Jan</button>', false)->assertSee('name="vat_period"', false);

        $this->actingAs($admin)
            ->post('/vatreport', ['vat_period' => 1, 'savevatperiod' => 1, 'fromdate' => '01/01/2031'])
            ->assertRedirect('/vatreport?fromdate=01%2F01%2F2031');
        $this->assertSame(1, (int) DB::table('tbl_config')->where('id', 1)->value('vat_period'));

        $this->actingAs($admin)->get('/vatreport')->assertOk()->assertSee('>Jan-Feb-Mar</button>', false)->assertDontSee('>Nov-Dec-Jan</button>', false);
        // the VAT Reports pages follow it
        $this->actingAs($admin)->get('/vatreportsales')->assertOk()->assertSee('Oct-Nov-Dec');
    }

    public function test_the_filament_action_saves_the_quarter(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        Livewire::actingAs($admin)
            ->test(VatReport::class)
            ->assertOk()
            ->callAction('vatPeriod', ['vat_period' => VatPeriods::MONTHLY])
            ->assertHasNoActionErrors();

        $this->assertSame(VatPeriods::MONTHLY, VatPeriods::setting());

        Livewire::actingAs($admin)->test(VatReport::class)->assertActionExists('quarter11')->assertSee('December');
        Livewire::actingAs($admin)->test(VatOnSales::class)->assertActionExists('quarter11');
    }
}
