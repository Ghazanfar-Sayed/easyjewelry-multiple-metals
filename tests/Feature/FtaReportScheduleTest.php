<?php

namespace Tests\Feature;

use App\Filament\Pages\ReportSchedules;
use App\Mail\ScheduledReportMail;
use App\Models\User;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportScheduler;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F22: scheduled reports (App\Services\Reports\ReportScheduler) and reports downloaded now —
 * the periods, the files, the e-mail and both pages.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaReportScheduleTest.php
 */
class FtaReportScheduleTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        Mail::fake();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        foreach (DB::table('tbl_report_run')->whereNotNull('file')->pluck('file') as $file) {
            if (in_array($file, $this->files, true)) {
                @unlink(storage_path('app/private/reports/'.$file));
            }
        }
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_periods_and_the_next_run(): void
    {
        // Thursday 12 November 2026
        $this->assertSame(['2026-11-02', '2026-11-08'], ReportScheduler::period('weekly', '2026-11-12'));
        $this->assertSame(['2026-10-01', '2026-10-31'], ReportScheduler::period('monthly', '2026-11-12'));
        $this->assertSame(['2025-01-01', '2025-12-31'], ReportScheduler::period('annually', '2026-11-12'));
        $this->assertSame('2026-11-16 07:00:00', ReportScheduler::nextRun('weekly', '2026-11-12 10:00:00'));
        $this->assertSame('2026-12-01 07:00:00', ReportScheduler::nextRun('monthly', '2026-11-12 10:00:00'));
        $this->assertSame('2027-01-01 07:00:00', ReportScheduler::nextRun('annually', '2026-11-12 10:00:00'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_period' => 1]);
        app(SiteConfig::class)->refresh();
        $this->assertSame(['2026-07-01', '2026-09-30'], ReportScheduler::period('quarterly', '2026-11-12'), 'the last VAT quarter that ended');
        $this->assertSame('2027-01-01 07:00:00', ReportScheduler::nextRun('quarterly', '2026-11-12 10:00:00'));
    }

    public function test_every_report_builds_a_readable_file(): void
    {
        foreach (array_keys(ReportCatalog::REPORTS) as $report) {
            [$name, , $content] = app(ReportScheduler::class)->generate($report, '2026-01-01', '2026-12-31', null, 'xlsx');
            $tmp = tempnam(sys_get_temp_dir(), 'ejt');
            file_put_contents($tmp, $content);
            $book = IOFactory::load($tmp);
            @unlink($tmp);
            $this->assertStringContainsString(ReportCatalog::label($report), (string) $book->getSheet(0)->getCell('A2')->getValue(), $report);
            $this->assertStringEndsWith('.xlsx', $name);
        }
        $this->assertSame(8, IOFactory::load($this->xlsx('vat_registers'))->getSheetCount(), 'one sheet per VAT register');

        [$name, $type, $csv] = app(ReportScheduler::class)->generate('vat_return', '2026-01-01', '2026-03-31', null, 'csv');
        $this->assertSame('text/csv; charset=UTF-8', $type);
        $this->assertStringContainsString('Standard rated supplies in Dubai', $csv);
    }

    private function xlsx(string $report): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ejt');
        file_put_contents($tmp, app(ReportScheduler::class)->generate($report, '2026-01-01', '2026-12-31', null, 'xlsx')[2]);

        return $tmp;
    }

    public function test_a_schedule_is_checked_run_when_due_and_mailed(): void
    {
        $this->assertSame('"not-an-email" is not an e-mail address.', ReportScheduler::save(['name' => 'X', 'report' => 'trial_balance', 'frequency' => 'monthly', 'recipients' => 'not-an-email'])[1]);
        [$id, $error] = ReportScheduler::save(['name' => 'Monthly TB', 'report' => 'trial_balance', 'frequency' => 'monthly', 'format' => 'csv', 'recipients' => 'Boss@Example.test; accountant@example.test']);
        $this->assertNull($error);
        $schedule = DB::table('tbl_report_schedule')->find($id);
        $this->assertSame('boss@example.test, accountant@example.test', $schedule->recipients);

        // not due yet, then due
        $scheduler = app(ReportScheduler::class);
        $this->assertSame(0, $scheduler->runDue(date('Y-m-d H:i:s')));
        $this->assertSame(1, $scheduler->runDue($schedule->next_run_at));
        $run = DB::table('tbl_report_run')->where('schedule_id', $id)->first();
        $this->files[] = $run->file;
        $this->assertSame('ok', $run->status);
        $this->assertFileExists(storage_path('app/private/reports/'.$run->file));
        $this->assertSame($run->sha256, hash_file('sha256', storage_path('app/private/reports/'.$run->file)));
        Mail::assertSent(ScheduledReportMail::class, fn (ScheduledReportMail $m) => $m->hasTo('boss@example.test') && $m->hasTo('accountant@example.test') && str_ends_with($m->name, '.csv'));
        $this->assertGreaterThan($schedule->next_run_at, DB::table('tbl_report_schedule')->where('id', $id)->value('next_run_at'), 'moved to the next period');

        // a paused schedule does not run
        DB::table('tbl_report_schedule')->where('id', $id)->update(['active' => 0, 'next_run_at' => now()->subDay()]);
        $this->assertSame(0, $scheduler->runDue());
    }

    public function test_both_pages(): void
    {
        $this->post('/reportschedules', ['saveschedule' => 1, 'name' => 'Weekly VAT', 'report' => 'vat_registers', 'frequency' => 'weekly', 'format' => 'xlsx', 'recipients' => 'vat@example.test'])
            ->assertSessionHas('swal', fn ($s) => $s['title'] === 'Schedule saved');
        $this->get('/reportschedules')->assertOk()->assertSee('Weekly VAT')->assertSee('vat@example.test');
        $this->get('/reportschedules?download=1&report=general_ledger&fromdate=2026-01-01&todate=2026-01-31&format=csv')
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="report_general_ledger_2026-01-01_2026-01-31.csv"');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ReportSchedules::class)->assertSee('Weekly VAT')
            ->callAction('create', ['name' => 'Yearly GL', 'report' => 'general_ledger', 'frequency' => 'annually', 'format' => 'xlsx', 'recipients' => 'gl@example.test', 'active' => true])
            ->assertHasNoActionErrors();
        $this->assertTrue(DB::table('tbl_report_schedule')->where('name', 'Yearly GL')->exists());

        $clerk = User::where('role', '<>', 1)->first();
        if ($clerk) {
            $this->actingAs($clerk)->get('/reportschedules')->assertForbidden();
        }
    }
}
