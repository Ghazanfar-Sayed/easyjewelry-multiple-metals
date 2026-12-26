<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\FinancialStatements;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Filament "Reports > Financial Statements" page (/admin/reports/financial-statements): every tab,
 * a comparison with % of Income, and the "Print all statements" pack (cover, contents, four statements).
 * The figures themselves are FinancialStatementsTest's; this checks the page draws them.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=bootstrap/cache/none.php vendor/bin/phpunit --no-configuration tests/Feature/FinancialStatementsPanelTest.php
 */
class FinancialStatementsPanelTest extends TestCase
{
    private User $admin;

    private array $filters = ['fromdate' => '2026-01-01', 'todate' => '2026-06-30'];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = 0;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_profit_and_loss_tab_is_the_default(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FinancialStatements::class, ['filters' => $this->filters])
            ->assertOk()
            ->assertSee(['Profit &amp; Loss', 'Balance Sheet', 'Cash Flows', 'Changes in Equity'], false)
            ->assertSeeInOrder(['Income', 'Total Income', 'Gross Profit', 'Net '])
            ->assertSee('1 Jan 2026 – 30 Jun 2026')
            ->assertSee('Print all statements');
    }

    public function test_every_tab_renders(): void
    {
        $page = fn (string $tab) => Livewire::actingAs($this->admin)
            ->withQueryParams(['tab' => $tab])
            ->test(FinancialStatements::class, ['filters' => $this->filters])
            ->assertOk();

        $page('balance')
            ->assertSeeInOrder(['Balance Sheet', 'As of 30 Jun 2026', 'Assets', 'Total Assets', 'Liabilities and Equity', 'Total Liabilities and Equity']);

        $page('cash')
            ->assertSeeInOrder(['Statement of Cash Flows', 'Operating Activities', 'Adjustments to reconcile', 'Net cash provided by operating activities',
                'Investing Activities', 'Financing Activities', 'Cash at beginning of period', 'Cash at end of period', 'Cash accounts'])
            ->assertSee('Agrees with the cash and bank balances');

        $page('equity')
            ->assertSeeInOrder(['Statement of Changes in Equity', 'Opening Balance Equity', 'Retained Earnings', 'Total Equity',
                'Balance at 01/01/2026', 'Contributions / (drawings)', 'Other movements', 'Balance at 30/06/2026']);

        // an unknown tab falls back to the P&L
        $page('nonsense')->assertSee('Total Income');
    }

    public function test_switching_tabs_and_comparing_with_percent_of_income(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FinancialStatements::class, ['filters' => $this->filters + ['compare' => 'previous_year', 'pct' => true]])
            ->assertOk()
            ->assertSee('compared with same period last year')
            ->assertSeeInOrder(['1 Jan 2026 – 30 Jun 2026', '% of Income', '1 Jan 2025 – 30 Jun 2025', '% of Income', 'Change', '% Change'])
            ->set('tab', 'balance')
            ->assertSeeInOrder(['As of 30 Jun 2026', 'As of 30 Jun 2025', 'Change', '% Change'])
            ->set('tab', 'equity')
            ->assertSee('Total Equity 1 Jan 2025 – 30 Jun 2025');
    }

    public function test_print_all_is_the_management_report_pack(): void
    {
        Livewire::actingAs($this->admin)
            ->withQueryParams(['pack' => 1])
            ->test(FinancialStatements::class, ['filters' => $this->filters])
            ->assertOk()
            ->assertDontSee('Print all statements')
            ->assertSeeInOrder(['Financial Statements', 'Prepared', 'Contents',
                '1. Profit &amp; Loss', '2. Balance Sheet', '3. Statement of Cash Flows', '4. Statement of Changes in Equity',
                'Total Income', 'Total Liabilities and Equity', 'Cash at end of period', 'Other movements'], false);
    }

    public function test_export_holds_the_open_statement(): void
    {
        Livewire::actingAs($this->admin)
            ->withQueryParams(['tab' => 'balance'])
            ->test(FinancialStatements::class, ['filters' => $this->filters])
            ->callAction('exportCsv')
            ->assertFileDownloaded();
    }

    public function test_the_print_link_keeps_the_tab(): void
    {
        $page = Livewire::actingAs($this->admin)
            ->withQueryParams(['tab' => 'cash'])
            ->test(FinancialStatements::class, ['filters' => $this->filters])
            ->instance();

        $this->assertStringContainsString('tab=cash', $page->printUrl());
        $this->assertStringContainsString('/admin/reports/financial-statements', $page->printUrl());
    }
}
