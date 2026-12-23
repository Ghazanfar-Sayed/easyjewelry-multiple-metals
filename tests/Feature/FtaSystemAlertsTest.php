<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemAlerts as SystemAlertsPage;
use App\Mail\SystemAlertMail;
use App\Models\User;
use App\Services\BackupService;
use App\Services\SiteConfig;
use App\Services\SystemAlerts;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F21: system alerts for the administrators (App\Services\SystemAlerts) — opened once per
 * condition, e-mailed, counted in the top bar, closed when the condition clears.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaSystemAlertsTest.php
 */
class FtaSystemAlertsTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        Mail::fake();
        DB::table('tbl_system_alert')->delete();
        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'vat_period' => 1, 'closing_date' => null]);
        app(SiteConfig::class)->refresh();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function open(string $code): ?object
    {
        return DB::table('tbl_system_alert')->where('code', $code)->whereNull('resolved_at')->first();
    }

    public function test_an_alert_opens_once_is_mailed_once_and_closes(): void
    {
        SystemAlerts::raise('test:one', 'danger', 'Something broke', 'details');
        SystemAlerts::raise('test:one', 'danger', 'Something broke', 'details again');
        $this->assertSame(1, DB::table('tbl_system_alert')->where('code', 'test:one')->count());
        $this->assertSame(2, (int) $this->open('test:one')->times);
        Mail::assertSent(SystemAlertMail::class, 1); // the reminder waits REMIND_DAYS
        Mail::assertSent(SystemAlertMail::class, fn (SystemAlertMail $m) => $m->hasTo($this->admin->useremail));

        $this->assertSame(1, SystemAlerts::count());
        SystemAlerts::dismiss((int) $this->open('test:one')->id, (int) $this->admin->userid);
        $this->assertSame(0, SystemAlerts::count(), 'dismissed: off the count, still open');
        $this->assertNotNull($this->open('test:one'));

        SystemAlerts::resolve('test:one');
        $this->assertNull($this->open('test:one'));
        SystemAlerts::raise('test:one', 'danger', 'Something broke again');
        $this->assertSame(2, DB::table('tbl_system_alert')->where('code', 'test:one')->count(), 'a new alert; the closed one is history');
    }

    public function test_vat_returns_due_and_overdue_and_the_closing_date(): void
    {
        // quarters from January: Jan-Mar 2033 ended 31/03, due 28/04
        SystemAlerts::check('2033-04-10');
        $this->assertSame('warning', $this->open('vat:2033-01-01:2033-03-31')->level);
        $this->assertStringContainsString('due by 28/04/2033', $this->open('vat:2033-01-01:2033-03-31')->title);
        $this->assertNotNull($this->open('closing-date'));

        SystemAlerts::check('2033-05-10');
        $this->assertSame('danger', $this->open('vat:2033-01-01:2033-03-31')->level);
        $this->assertStringContainsString('overdue', $this->open('vat:2033-01-01:2033-03-31')->title);

        // filed and a closing date set: both close at the next check
        $this->row('tbl_vat_return', ['period_from' => '2033-01-01', 'period_to' => '2033-03-31', 'status' => 'filed', 'fta_reference' => 'X', 'manual_json' => '{}', 'boxes_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => '12-31']);
        app(SiteConfig::class)->refresh();
        SystemAlerts::check('2033-05-11');
        $this->assertNull($this->open('vat:2033-01-01:2033-03-31'));
        $this->assertNull($this->open('closing-date'));

        // not VAT registered: no VAT alerts at all
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '']);
        app(SiteConfig::class)->refresh();
        SystemAlerts::check('2033-08-10');
        $this->assertSame(0, DB::table('tbl_system_alert')->where('code', 'like', 'vat:%')->whereNull('resolved_at')->count());
    }

    public function test_backups_raise_and_close_their_alerts(): void
    {
        config(['legacy.backup_enabled' => true]);
        DB::table('tbl_backup_file')->update(['created_at' => now()->subDays(5)]);
        SystemAlerts::check();
        $this->assertSame('danger', $this->open('backup:missing')->level);

        // a backup that fails its check
        $id = $this->row('tbl_backup_file', ['kind' => 'manual', 'file' => 'ej-missing-file.ejbk', 'created_at' => now(), 'counts_json' => '{}']);
        app(BackupService::class)->verify(DB::table('tbl_backup_file')->find($id));
        $this->assertStringContainsString('ej-missing-file.ejbk', $this->open('backup:verify')->message);

        SystemAlerts::check();
        $this->assertNull($this->open('backup:missing'), 'a backup is recent again');
    }

    public function test_both_pages_and_the_counts(): void
    {
        SystemAlerts::raise('test:page', 'warning', 'Page test alert', 'shown in both UIs', '/vatreturn');

        $this->actingAs($this->admin)->get('/dailyreport')->assertOk()->assertSee('href="'.url('/systemalerts').'"', false)->assertSee('navbar-badge', false);
        $this->actingAs($this->admin)->get('/systemalerts')->assertOk()->assertSee('Page test alert')->assertSee('shown in both UIs');
        $this->actingAs($this->admin)->post('/systemalerts', ['dismiss' => $this->open('test:page')->id])->assertRedirect('/systemalerts');
        $this->assertNotNull($this->open('test:page')->dismissed_at);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(SystemAlertsPage::class)->assertSee('Page test alert')->assertSee('dismissed by');

        $clerk = User::where('role', '<>', 1)->first();
        if ($clerk) {
            $this->actingAs($clerk)->get('/systemalerts')->assertForbidden();
        }
    }
}
