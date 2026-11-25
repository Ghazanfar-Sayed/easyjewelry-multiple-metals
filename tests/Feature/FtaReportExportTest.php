<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Pages\Reports\Vat\VatOnSales;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\SystemAuditLog;
use App\Mail\ScheduledReportMail;
use App\Models\Account;
use App\Models\User;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportCell;
use App\Services\Reports\ReportFile;
use App\Services\Reports\ReportScheduler;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.8: PDF output of the scheduled / ad-hoc reports (ReportFile, mPDF) and the Export action
 * (Excel / CSV / PDF) of every panel report page (ExportsReport): the file holds the page's rows, it is
 * logged in the System Audit Log and only a user who may open the page gets it.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaReportExportTest.php
 */
class FtaReportExportTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        Mail::fake();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink(storage_path('app/private/reports/'.$file));
        }
        DB::rollBack();

        parent::tearDown();
    }

    private function pdfText(string $content): string
    {
        return (new Parser)->parseContent($content)->getText();
    }

    public function test_every_catalog_report_makes_a_pdf(): void
    {
        foreach (array_keys(ReportCatalog::REPORTS) as $report) {
            [$name, $type, $content] = app(ReportScheduler::class)->generate($report, '2026-01-01', '2026-03-31', null, 'pdf');
            $this->assertStringStartsWith('%PDF', $content, $report);
            $this->assertSame('application/pdf', $type);
            $this->assertSame('report_'.$report.'_2026-01-01_2026-03-31.pdf', $name);
            $text = $this->pdfText($content);
            $this->assertStringContainsString('01/01/2026 – 31/03/2026', $text, $report);
            $this->assertStringContainsString('Page 1 of', $text, $report);
        }

        $text = $this->pdfText(app(ReportScheduler::class)->generate('vat_return', '2026-01-01', '2026-03-31', null, 'pdf')[2]);
        $this->assertStringContainsString('Standard rated supplies in Dubai', $text);
        $this->assertStringContainsString((string) cfg('company_name'), $text);
        if ((string) cfg('trn') !== '') {
            $this->assertStringContainsString('TRN '.cfg('trn'), $text);
        }
    }

    public function test_the_pdf_prints_arabic(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['company_name_ar' => 'مجوهرات الوحدة']);
        app(SiteConfig::class)->refresh();

        [, , $content] = app(ReportFile::class)->document('pdf', 'Test', 'As of today', [['title' => 'Test', 'headers' => ['Name', 'Amount'], 'rows' => [['محمد علي', 12.5]]]], 'test');
        $this->assertStringStartsWith('%PDF', $content);
        // the Arabic is embedded as a font subset (shaped glyphs), so the file carries the DejaVu font
        $this->assertStringContainsString('DejaVuSans', $content);
    }

    public function test_a_scheduled_pdf_is_kept_with_its_checksum_and_mailed(): void
    {
        foreach (array_keys(ReportCatalog::REPORTS) as $report) {
            [$id, $error] = ReportScheduler::save(['name' => 'PDF '.$report, 'report' => $report, 'frequency' => 'monthly', 'format' => 'pdf', 'recipients' => 'boss@example.test']);
            $this->assertNull($error);
            $this->assertSame('pdf', DB::table('tbl_report_schedule')->where('id', $id)->value('format'));

            $run = app(ReportScheduler::class)->run(DB::table('tbl_report_schedule')->find($id), '2026-04-15', (int) $this->admin->id);
            $this->files[] = (string) $run->file;
            $this->assertSame('ok', $run->status, $report.': '.$run->message);
            $this->assertStringEndsWith('.pdf', $run->file);
            $path = storage_path('app/private/reports/'.$run->file);
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($path));
            $this->assertSame($run->sha256, hash_file('sha256', $path));
        }

        Mail::assertSent(ScheduledReportMail::class, count(ReportCatalog::REPORTS));
        Mail::assertSent(ScheduledReportMail::class, fn (ScheduledReportMail $m) => $m->type === 'application/pdf' && str_ends_with($m->name, '.pdf')
            && $m->attachments()[0]->as === $m->name);
    }

    public function test_download_now_offers_pdf_in_both_uis_and_is_logged(): void
    {
        $this->get('/reportschedules')->assertOk()->assertSee('PDF (.pdf)');
        $response = $this->get('/reportschedules?download=1&report=trial_balance&fromdate=01/01/2026&todate=31/03/2026&format=pdf')->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertTrue(DB::table('tbl_change_log')->where('action', 'Exported')->where('label', 'like', 'Report: Trial balance (01/01/2026 – 31/03/2026) as PDF%')->exists());
    }

    public function test_the_export_holds_the_rows_of_the_page(): void
    {
        $party = $this->row('tbl_party', ['party_name' => 'Export Test Party', 'type' => 1, 'branch' => 1, 'currency' => 1]);

        $component = Livewire::test(PartyBalances::class, ['filters' => ['todate' => date('Y-m-d'), 'showzero' => true]])
            ->callAction('exportCsv');
        $csv = $this->download($component);
        $this->assertStringContainsString('Party Balances', $csv);
        // the default tab "All metals" (more than one metal): a gram column per metal, then the money;
        // a metal tab its own grams only
        $this->assertMatchesRegularExpression('~Type,Name,"Gold Balance \(g\)",("[^"]+ Balance \(g\)",)*"Currency Balance"~', $csv);
        $gold = $this->download(Livewire::withQueryParams(['metal' => 'gold'])->test(PartyBalances::class, ['filters' => ['todate' => date('Y-m-d'), 'showzero' => true]])->callAction('exportCsv'));
        $this->assertStringContainsString('Type,Name,"Gold Balance","Currency Balance"', $gold);
        $this->assertStringContainsString('Export Test Party', $csv);
        $this->assertStringContainsString('GRAND TOTAL', $csv);
        $this->assertSame(1, substr_count($csv, 'TOTAL'), 'no TOTAL line per party type, only the overall total');

        $rows = count((new PartyBalances)->rows(date('Y-m-d'), true));
        $this->assertSame($rows, substr_count(explode('"Currency Balance"', $csv, 2)[1], "\n") - 1, 'one line per row of the page');
        $this->assertTrue(DB::table('tbl_change_log')->where('action', 'Exported')->where('label', 'like', 'Report: Party Balances (%) as CSV')->exists(), 'logged');

        // Excel: the figures are numbers
        $xlsx = $this->download(Livewire::test(PartyBalances::class, ['filters' => ['todate' => date('Y-m-d'), 'showzero' => true]])->callAction('exportXlsx'));
        $tmp = tempnam(sys_get_temp_dir(), 'ejt');
        file_put_contents($tmp, $xlsx);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        @unlink($tmp);
        $this->assertSame('Name', $sheet->getCell('B5')->getValue());
        $this->assertIsFloat($sheet->getCell('C6')->getValue(), 'the metal balance is a number');
        $this->assertStringContainsString('" g"', $sheet->getStyle('C6')->getNumberFormat()->getFormatCode());

        $pdf = $this->download(Livewire::test(PartyBalances::class, ['filters' => ['todate' => date('Y-m-d'), 'showzero' => true]])->callAction('exportPdf'));
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('Export Test Party', $this->pdfText($pdf));
        unset($party);
    }

    public function test_pages_with_their_own_layout_export_their_figures(): void
    {
        $csv = $this->download(Livewire::test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => '2026-01-01', 'todate' => '2026-03-31']])->callAction('exportCsv'));
        $this->assertStringContainsString('01/01/2026 – 31/03/2026', $csv);
        $this->assertStringContainsString('Debit', $csv);
        $this->assertStringContainsString('Total', $csv);

        $csv = $this->download(Livewire::test(VatReturn::class)->callAction('exportCsv'));
        $this->assertStringContainsString('Standard rated supplies in Dubai', $csv);

        $csv = $this->download(Livewire::test(VatOnSales::class, ['filters' => ['fromdate' => '2026-01-01', 'todate' => '2026-12-31']])->callAction('exportCsv'));
        $this->assertStringContainsString('VAT', $csv);

        $csv = $this->download(Livewire::test(SystemAuditLog::class)->callAction('exportCsv'));
        $this->assertStringContainsString('System Audit Log', $csv);
    }

    public function test_every_panel_report_page_exports(): void
    {
        $failed = [];
        foreach ($this->exportingPages() as $page) {
            if (! $page::canAccess()) {
                continue;
            }
            try {
                $query = match ($page) {
                    AccountStatement::class => ['id' => DB::table('tbl_account')->where('type', '<>', Account::SHAREHOLDERS)->value('id')],
                    PartyStatement::class => ['id' => DB::table('tbl_party')->value('id')],
                    default => [],
                };
                $component = Livewire::withQueryParams($query)->test($page)->callAction('exportXlsx');
                $content = $this->download($component);
                if (! str_starts_with($content, 'PK')) {
                    $failed[] = $page.': no .xlsx';
                }
            } catch (\Throwable $e) {
                $failed[] = $page.': '.$e->getMessage();
            }
        }
        $this->assertSame([], $failed);
        $this->assertGreaterThan(40, count($this->exportingPages()));
    }

    public function test_a_user_who_cannot_open_the_page_gets_no_file(): void
    {
        // a clerk whose role opens Party Balances and nothing else of the reports
        $role = $this->row('tbl_role', ['name' => 'Export test role', 'allowedurls' => 'partybalances.php,dailyreport.php']);
        $clerk = User::find($this->row('tbl_user', ['username' => 'exportclerk', 'useremail' => 'exportclerk@example.test', 'password' => bcrypt('Secret-123'), 'branch' => 1, 'role' => $role,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]));
        $this->actingAs($clerk);
        $before = DB::table('tbl_change_log')->where('action', 'Exported')->count();

        $this->assertTrue(PartyBalances::canAccess());
        $this->assertStringContainsString('Party Balances', $this->download(Livewire::test(PartyBalances::class)->callAction('exportCsv')));

        foreach ([TrialBalance::class, VatReturn::class, SystemAuditLog::class, VatOnSales::class] as $page) {
            $this->assertFalse($page::canAccess(), $page);
            Livewire::test($page)->assertForbidden();
        }
        $this->get('/reportschedules?download=1&report=trial_balance&format=pdf')->assertForbidden();

        // even called on a page instance directly, the export refuses
        try {
            (fn () => $this->exportReport('csv'))->call(new TrialBalance);
            $this->fail('A file was handed to a user who cannot open the page');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame($before + 1, DB::table('tbl_change_log')->where('action', 'Exported')->count(), 'only the allowed file is logged');
    }

    public function test_a_figure_cell(): void
    {
        $cell = ReportCell::fromHtml('1,234.50 <b>AED</b>');
        $this->assertSame([1234.5, '#,##0.00" AED"', '1,234.50 AED', false], [$cell->number, $cell->format, $cell->text, $cell->bold]);
        $this->assertSame(-12.345, ReportCell::fromHtml('<b>-12.345 <b>g</b></b>')->number);
        $this->assertTrue(ReportCell::fromHtml('<b>TOTAL</b>')->bold);
        $this->assertNull(ReportCell::fromHtml('00123')->number, 'a code keeps its leading zero');
        $this->assertNull(ReportCell::fromHtml('01/02/2026')->number);
        $this->assertSame("A\nB", ReportCell::fromHtml('A<br>B &nbsp;')->text);
    }

    /** @return list<class-string> every panel page that uses ExportsReport */
    private function exportingPages(): array
    {
        $pages = [];
        foreach (Finder::create()->files()->in(app_path('Filament/Pages'))->name('*.php') as $file) {
            $class = 'App\\Filament\\Pages\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (class_exists($class) && ! (new \ReflectionClass($class))->isAbstract() && in_array(ExportsReport::class, $this->traits($class), true)) {
                $pages[] = $class;
            }
        }
        sort($pages);

        return $pages;
    }

    private function traits(string $class): array
    {
        $traits = [];
        do {
            $traits = array_merge($traits, class_uses($class));
        } while ($class = get_parent_class($class));

        return $traits;
    }

    private function download($component): string
    {
        $download = $component->effects['download'] ?? null;
        $this->assertNotNull($download, 'a file is handed out');

        return base64_decode($download['content']);
    }
}
