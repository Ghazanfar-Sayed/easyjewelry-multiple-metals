<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Classic page "Reports > Financial Statements" (/financialstatements, FinancialstatementsController):
 * every tab, the comparison columns, % of Income and the "Print all statements" pack render for the
 * seeded admin. The figures themselves are FinancialStatementsService's (its own tests).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=bootstrap/cache/none.php vendor/bin/phpunit --no-configuration tests/Feature/FinancialStatementsPageTest.php
 */
class FinancialStatementsPageTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.two_factor.enabled' => false]);
        $this->admin = User::where('role', 1)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    private function page(string $query = '')
    {
        return $this->actingAs($this->admin)->get('/financialstatements'.$query)->assertOk();
    }

    public function test_the_profit_and_loss_tab_opens_first(): void
    {
        $this->page('?fromdate=01/01/2026&todate=31/03/2026')
            ->assertSee('Financial Statements')
            ->assertSee('Profit &amp; Loss', false)
            ->assertSee('Net Pro', false)
            ->assertSee('1 January 2026 – 31 March 2026')
            ->assertSee('Trial balance balanced')
            ->assertSee('Print all statements')
            ->assertSee('% of Income');
    }

    public function test_every_tab_renders_its_statement(): void
    {
        $this->page('?tab=balance')
            ->assertSee('Balance Sheet')
            ->assertSee('Total Liabilities and Equity')
            ->assertSee('As of');

        $this->page('?tab=cashflow')
            ->assertSee('Statement of Cash Flows')
            ->assertSee('Net cash provided by operating activities')
            ->assertSee('Adjustments to reconcile Net Profit')
            ->assertSee('Cash at beginning of period')
            ->assertSee('Cash at end of period')
            ->assertSee('Cash accounts')
            ->assertSee('the cash and bank balances');

        $this->page('?tab=equity')
            ->assertSee('Statement of Changes in Equity')
            ->assertSee('Opening Balance Equity')
            ->assertSee('Retained Earnings')
            ->assertSee('Total Equity')
            ->assertSee('Contributions / (drawings)');
    }

    public function test_the_comparison_and_percent_of_income_add_their_columns(): void
    {
        $this->page('?compare=previous_year&pct=1&fromdate=01/01/2026&todate=31/03/2026')
            ->assertSee('1 Jan 2025 – 31 Mar 2025')
            ->assertSee('% Change')
            ->assertSee('% of Income');

        $this->page('?tab=equity&compare=previous_period&fromdate=01/04/2026&todate=30/06/2026')
            ->assertSee('Comparison:');
    }

    public function test_print_all_is_the_management_report_pack(): void
    {
        $this->page('?all=1&print=1')
            ->assertSee('Contents')
            ->assertSee('ej-fs-cover', false)
            ->assertSee('Profit &amp; Loss', false)
            ->assertSee('Total Liabilities and Equity')
            ->assertSee('Net cash provided by operating activities')
            ->assertSee('Statement of Changes in Equity')
            ->assertSee('Back to the statements')
            ->assertDontSee('Print all statements');
    }

    public function test_an_unknown_tab_or_comparison_falls_back(): void
    {
        $this->page('?tab=nope&compare=nope')
            ->assertSee('Net Pro', false)
            ->assertDontSee('% Change');
    }
}
