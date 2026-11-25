<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\YearEndStatement;
use App\Models\PartyType;
use App\Models\User;
use App\Services\YearEndStatementService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Year-End Statement on a branch of its own, over two years:
 *
 *   opening   cash 10,000 (Opening Balance Equity)
 *   2025      the partner pays in 50,000; a Fix invoice of 4,000 gold + 1,000 making + 250 VAT
 *             (10 g), paid in cash; rent 1,200                               net profit 3,800
 *   2026      a Fix invoice of 2,500 gold + 500 making + 150 VAT (5 g), not paid; rent 800
 *                                                                           net profit 2,200
 *
 * Every figure is worked out by hand from those documents.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/YearEndStatementTest.php
 */
class YearEndStatementTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $cash;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'YE Test Branch', 'closing_date' => '12-31']);
        ClosingDate::instance()->refresh();

        $this->cash = $this->row('tbl_account', ['name' => 'YE Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => 10000]);
        $rent = $this->row('tbl_account', ['name' => 'YE Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $partner = $this->party('YE Partner', PartyType::partnerIds()[0]);
        $this->customer = $this->party('YE Customer', 1);

        $this->journal('2025-01-10', $partner, 1, $this->cash, 0, 50000);
        $this->invoice('2025-06-01', subtotal: 5000, making: 1000, vat: 250, pure: 10);
        $this->row('tbl_transaction_currency', ['type' => 2, 'date' => '2025-06-02', 'party' => $this->customer, 'currency' => 1, 'bank_account' => $this->cash, 'amount' => 5250, 'branch' => $this->branch]);
        $this->journal('2025-07-01', $this->cash, 0, $rent, 0, 1200);

        $this->invoice('2026-02-01', subtotal: 3000, making: 500, vat: 150, pure: 5);
        $this->journal('2026-03-01', $this->cash, 0, $rent, 0, 800);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    public function test_the_profit_and_loss_is_the_year_only(): void
    {
        $ye = $this->build(2025);

        $this->assertSame(['2025-01-01', '2025-12-31'], [$ye['from'], $ye['to']]);
        // the metal sales line by its key: its label is "Sales — Gold" before the metal types, "Sales — Metal" after
        $income = array_column($ye['pnl']['sections']['income']['rows'], 'amount', 'key');
        ksort($income);
        $this->assertEqualsWithDelta(['sales_gold' => 4000, 'sales_making' => 1000], $income, 1e-6);
        $this->assertEqualsWithDelta(['YE Rent' => 1200], $this->amounts($ye['pnl']['sections']['expenses']), 1e-6);
        $this->assertEqualsWithDelta(5000, $ye['pnl']['gross_profit'], 1e-6);
        $this->assertEqualsWithDelta(3800, $ye['pnl']['net_profit'], 1e-6);

        $ye = $this->build(2026);

        $this->assertEqualsWithDelta(3000, $ye['pnl']['sections']['income']['total'], 1e-6);
        $this->assertEqualsWithDelta(2200, $ye['pnl']['net_profit'], 1e-6);
    }

    public function test_the_balance_sheet_balances_at_the_year_end(): void
    {
        $ye = $this->build(2025);
        $groups = $ye['balance']['groups'];

        $this->assertEqualsWithDelta(['YE Cash' => 10000 + 50000 + 5250 - 1200], $this->amounts($groups['assets']), 1e-6);
        $this->assertEqualsWithDelta(['VAT Payable' => 250], $this->amounts($groups['liabilities']), 1e-6);
        $this->assertEqualsWithDelta(50000 + 10000 + 3800, $groups['equity']['total'], 1e-6);
        $this->assertTrue($ye['balance']['balanced']);

        // the next year: 2025's profit is Retained Earnings, the unpaid invoice a receivable
        $ye = $this->build(2026);
        $groups = $ye['balance']['groups'];
        $assets = $this->amounts($groups['assets']);
        $equity = $this->amounts($groups['equity']);

        $this->assertEqualsWithDelta(64050 - 800, $assets['YE Cash'], 1e-6);
        $this->assertEqualsWithDelta(3150, $assets['Receivable — '.PartyType::name(1)], 1e-6);
        $this->assertEqualsWithDelta(3800, $equity['Retained Earnings'], 1e-6);
        $this->assertEqualsWithDelta(2200, $equity['Profit for the year'], 1e-6);
        $this->assertEqualsWithDelta(400, $groups['liabilities']['total'], 1e-6);
        $this->assertEqualsWithDelta($groups['assets']['total'], $groups['liabilities']['total'] + $groups['equity']['total'], 1e-6);
        $this->assertTrue($ye['balance']['balanced']);
    }

    public function test_the_gold_carries_from_one_year_to_the_next(): void
    {
        $physical = $this->build(2025)['gold']['sides']['physical'];
        $this->assertEqualsWithDelta(['opening' => 0, 'in' => 0, 'out' => 10, 'closing' => -10], array_diff_key($physical, ['label' => 1]), 1e-6);

        $physical = $this->build(2026)['gold']['sides']['physical'];
        $this->assertEqualsWithDelta(['opening' => -10, 'in' => 0, 'out' => 5, 'closing' => -15], array_diff_key($physical, ['label' => 1]), 1e-6);
    }

    public function test_the_year_ends_on_the_closing_day_and_says_whether_it_is_locked(): void
    {
        // the branch closes on 31/12, so 2025 is locked and 2026 is still running
        $this->assertTrue($this->build(2025)['status']['closed']);
        $this->assertSame(['in_progress' => true, 'closed' => false], array_intersect_key($this->build(2026)['status'], ['in_progress' => 1, 'closed' => 1]));

        // a year that ends on 31/03: 2026 runs from 1 April 2025
        DB::table('tbl_branch')->where('id', $this->branch)->update(['closing_date' => '03-31']);
        ClosingDate::instance()->refresh();

        $ye = $this->build(2026);
        $this->assertSame(['2025-04-01', '2026-03-31'], [$ye['from'], $ye['to']]);
        $this->assertSame('2025/26', YearEndStatementService::label('03-31', 2026));
        // both invoices and both rents fall in April 2025 – March 2026
        $this->assertEqualsWithDelta(5000 + 3000, $ye['pnl']['sections']['income']['total'], 1e-6);
        $this->assertEqualsWithDelta(['YE Rent' => 1200 + 800], $this->amounts($ye['pnl']['sections']['expenses']), 1e-6);

        $this->assertSame(2026, YearEndStatementService::lastEndedYear('03-31', '2026-11-05'));
        $this->assertSame(2025, YearEndStatementService::lastEndedYear('12-31', '2026-11-05'));
        $this->assertArrayHasKey(2027, YearEndStatementService::years('03-31', '2026-11-05'));
    }

    public function test_the_classic_page_renders_the_statement(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/yearendstatement?year=2025&branch='.$this->branch)
            ->assertOk()
            ->assertSee('Year-End Statement')
            ->assertSee('1 Jan 2025 – 31 Dec 2025')
            ->assertSee('Net profit for the year')
            ->assertSee('3,800.00')
            ->assertSee('Retained Earnings', false) // in the explanatory line
            ->assertSee('accountstatement?id='.$this->cash, false)
            ->assertDontSee('Out of balance');
    }

    public function test_the_filament_page_renders_the_statement(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($admin)
            ->test(YearEndStatement::class, ['filters' => ['year' => 2026, 'branch' => $this->branch]])
            ->assertOk()
            ->assertSee('Year-End Statement')
            ->assertSee('Profit for the year')
            ->assertSee('2,200.00')
            ->assertDontSee('Out of balance')
            ->set('filters.year', 2025)
            ->assertSee('3,800.00');
    }

    // ------------------------------------------------------------------ helpers

    private function build(int $year): array
    {
        BalanceCache::flush();

        return app(YearEndStatementService::class)->build($year, $this->branch);
    }

    /** @return array<string, float> label => amount of a P&L section / balance sheet group */
    private function amounts(array $section): array
    {
        $out = [];
        foreach ($section['rows'] as $line) {
            $out[$line['label']] = $line['amount'];
        }
        ksort($out);

        return $out;
    }

    private function party(string $name, int $type): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'YE-'.md5($name), 'type' => $type, 'currency' => 1, 'branch' => $this->branch]);
    }

    private function invoice(string $date, float $subtotal, float $making, float $vat, float $pure): void
    {
        $this->row('tbl_invoice', [
            'invoicetype' => 2, 'date' => $date, 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'subtotalmaking' => $making, 'totalmaking' => $making, 'vat' => $vat,
            'total' => $subtotal + $vat, 'totalpweight' => $pure, 'branch' => $this->branch,
        ]);
    }

    private function journal(string $date, int $from, int $fromParty, int $to, int $toParty, float $amount): void
    {
        $this->row('tbl_journal', ['date' => $date, 'from_account' => $from, 'from_party' => $fromParty, 'to_account' => $to, 'to_party' => $toParty, 'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'branch' => $this->branch]);
    }
}
