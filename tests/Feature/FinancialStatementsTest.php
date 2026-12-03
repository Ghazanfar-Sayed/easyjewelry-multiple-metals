<?php

namespace Tests\Feature;

use App\Models\PartyType;
use App\Services\FinancialStatementsService;
use App\Services\YearEndStatementService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Financial Statements on a branch of its own (financial year = calendar year), over two years:
 *
 *   openings  cash 10,000 from the partner (Shareholders); a customer owes 500 (Opening Balance Equity)
 *   2025      the partner pays in 50,000; a Fix invoice 4,000 gold + 1,000 making + 250 VAT, paid in
 *             cash; rent 1,200 from cash                                          net profit 3,800
 *   2026      a Fix invoice 2,500 gold + 500 making + 150 VAT, 1,000 of it received; a Fix bill
 *             1,800 gold + 200 making + 100 VAT, 1,500 of it paid; a rent cheque 800 + 40 VAT;
 *             equipment (Fix/Deposit Asset) bought for 3,000 cash; the partner pays in 20,000 and
 *             brings a metal opening of 300 making                               net profit 200
 *
 * Cash flow 2026 by hand: 200 − 2,150 receivable + 600 payable + 10 VAT − 300 metal stock = −1,640
 * operating, −3,000 investing, +20,300 financing = +15,660 = cash 64,050 → 79,710.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=bootstrap/cache/none.php vendor/bin/phpunit --no-configuration tests/Feature/FinancialStatementsTest.php
 */
class FinancialStatementsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $cash;

    private int $equipment;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'FS Test Branch', 'closing_date' => '12-31']);
        ClosingDate::instance()->refresh();

        $this->partner = $this->party('FS Partner', PartyType::partnerIds()[0]);
        $customer = $this->party('FS Customer', 1, 500, 1);
        $supplier = $this->party('FS Supplier', 2);

        $this->cash = $this->row('tbl_account', ['name' => 'FS Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => 10000, 'opening_from_party' => $this->partner]);
        $rent = $this->row('tbl_account', ['name' => 'FS Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->equipment = $this->row('tbl_account', ['name' => 'FS Equipment', 'type' => 7, 'parentcategory' => 7, 'currency' => 1, 'branch' => $this->branch]);

        // 2025
        $this->journal('2025-01-10', $this->partner, 1, $this->cash, 0, 50000);
        $this->document('tbl_invoice', 'invoicetype', '2025-06-01', $customer, subtotal: 5000, making: 1000, vat: 250);
        $this->cashVoucher('2025-06-02', 2, $customer, 5250);
        $this->journal('2025-07-01', $this->cash, 0, $rent, 0, 1200);

        // 2026
        $this->document('tbl_invoice', 'invoicetype', '2026-02-01', $customer, subtotal: 3000, making: 500, vat: 150);
        $this->cashVoucher('2026-02-10', 2, $customer, 1000);
        $this->document('tbl_bill', 'billtype', '2026-03-01', $supplier, subtotal: 2000, making: 200, vat: 100);
        $this->cashVoucher('2026-03-05', 1, $supplier, 1500);
        $main = $this->row('tbl_expense_main', ['date' => '2026-04-01', 'expense_account' => $this->cash, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 800, 'vat' => 40, 'total' => 840, 'branch' => $this->branch]);
        $this->row('tbl_expense', ['expense_id' => $main, 'date' => '2026-04-01', 'expense_account' => $this->cash, 'bank_account' => $rent, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 800, 'vat' => 40, 'total' => 840]);
        $this->journal('2026-05-01', $this->cash, 0, $this->equipment, 0, 3000);
        $this->journal('2026-06-01', $this->partner, 1, $this->cash, 0, 20000);
        $opening = $this->row('tbl_opening', ['date' => '2026-07-01', 'from_party' => $this->partner, 'totalmaking' => 300, 'subtotalmaking' => 300, 'branch' => $this->branch]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'gweight' => 1, 'pweight' => 1, 'totalmaking' => 300, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    public function test_profit_and_loss_and_balance_sheet_match_the_year_end_statement(): void
    {
        foreach ([2025, 2026] as $year) {
            BalanceCache::flush();
            $ye = app(YearEndStatementService::class)->build($year, $this->branch, null, false);
            $fs = $this->build($year.'-01-01', $year.'-12-31');

            foreach ($ye['pnl']['sections'] as $key => $section) {
                $this->assertEqualsWithDelta($this->byKey($section['rows']), $this->byKey($fs['pnl']['sections'][$key]['rows']), 1e-6, "$year P&L $key");
                $this->assertEqualsWithDelta($section['total'], $fs['pnl']['sections'][$key]['total']['amount'], 1e-6);
            }
            $this->assertEqualsWithDelta($ye['pnl']['gross_profit'], $fs['pnl']['gross_profit']['amount'], 1e-6);
            $this->assertEqualsWithDelta($ye['pnl']['net_profit'], $fs['pnl']['net_profit']['amount'], 1e-6);

            foreach ($ye['balance']['groups'] as $key => $group) {
                $this->assertEqualsWithDelta($this->byKey($group['rows']), $this->byKey($fs['balance']['groups'][$key]['rows']), 1e-6, "$year BS $key");
                $this->assertEqualsWithDelta($group['total'], $fs['balance']['groups'][$key]['total']['amount'], 1e-6);
            }
            $this->assertTrue($fs['balance']['balanced']);
            $this->assertTrue($fs['checks']['all'], "$year checks");
        }

        $this->assertEqualsWithDelta(3800, $this->build('2025-01-01', '2025-12-31')['pnl']['net_profit']['amount'], 1e-6);
        $this->assertEqualsWithDelta(200, $this->build('2026-01-01', '2026-12-31')['pnl']['net_profit']['amount'], 1e-6);
    }

    public function test_the_cash_flow_reconciles_to_the_bank_balances(): void
    {
        $cf = $this->build('2026-01-01', '2026-12-31')['cash_flow'];
        $operating = $cf['sections']['operating'];

        $this->assertEqualsWithDelta(200, $operating['net_profit']['amount'], 1e-6);
        $this->assertEqualsWithDelta([
            'Receivable — '.PartyType::name(1) => -2150,
            'Payable — '.PartyType::name(2) => 600,
            'VAT Payable' => 10,
            'stock_making' => -300,
        ], $this->operatingLines($operating['rows']), 1e-6);
        $this->assertEqualsWithDelta(-1640, $operating['total']['amount'], 1e-6);
        $this->assertEqualsWithDelta(['account:'.$this->equipment => -3000], $this->byKey($cf['sections']['investing']['rows']), 1e-6);
        $this->assertEqualsWithDelta(['shareholders' => 20300], $this->byKey($cf['sections']['financing']['rows']), 1e-6);

        $this->assertEqualsWithDelta(15660, $cf['net_change']['amount'], 1e-6);
        $this->assertEqualsWithDelta(64050, $cf['cash_start']['amount'], 1e-6);
        $this->assertEqualsWithDelta(79710, $cf['cash_end']['amount'], 1e-6);
        $this->assertEqualsWithDelta(79710, $cf['cash_end_per_books']['amount'], 1e-6);
        $this->assertTrue($cf['reconciled']);

        // any period, any cut: the statement always reconciles
        foreach ([['2025-01-01', '2025-12-31'], ['2025-03-01', '2026-02-15'], ['2026-03-02', '2026-05-31'], ['2024-01-01', '2026-12-31']] as [$from, $to]) {
            $fs = $this->build($from, $to);
            $this->assertTrue($fs['cash_flow']['reconciled'], "cash flow {$from}..{$to}");
            $this->assertTrue($fs['checks']['all'], "checks {$from}..{$to}");
        }
    }

    public function test_the_closing_equity_is_the_balance_sheet_equity(): void
    {
        $fs = $this->build('2026-01-01', '2026-12-31');
        $rows = array_column($fs['equity']['rows'], null, 'key');

        $this->assertEqualsWithDelta(['shareholders' => 60000, 'opening_equity' => 500, 'retained' => 3800, 'total' => 64300], array_intersect_key($rows['start'], array_flip(['shareholders', 'opening_equity', 'retained', 'total'])), 1e-6);
        $this->assertEqualsWithDelta(200, $rows['profit']['retained'], 1e-6);
        $this->assertEqualsWithDelta(20300, $rows['contributions']['shareholders'], 1e-6);
        $this->assertEqualsWithDelta(0, $rows['other']['total'], 1e-6);
        $this->assertEqualsWithDelta(84800, $rows['end']['total'], 1e-6);
        $this->assertEqualsWithDelta($fs['balance']['groups']['equity']['total']['amount'], $rows['end']['total'], 1e-6);
        $this->assertTrue($fs['checks']['equity']);
    }

    public function test_same_period_last_year_matches_rows_by_key(): void
    {
        $fs = $this->build('2026-01-01', '2026-12-31', 'previous_year', true);

        $this->assertSame(['from' => '2025-01-01', 'to' => '2025-12-31', 'label' => '01/01/2025 – 31/12/2025'], $fs['compare_period']);
        $income = array_column($fs['pnl']['sections']['income']['rows'], null, 'key');
        $this->assertEqualsWithDelta(['amount' => 2500, 'compare' => 4000, 'change' => -1500, 'change_pct' => -37.5], array_intersect_key($income['sales_gold'], array_flip(['amount', 'compare', 'change', 'change_pct'])), 1e-6);
        $this->assertEqualsWithDelta(2500 / 3000 * 100, $income['sales_gold']['pct'], 1e-6);
        $this->assertEqualsWithDelta(4000 / 5000 * 100, $income['sales_gold']['compare_pct'], 1e-6);
        $this->assertEqualsWithDelta(200 / 3000 * 100, $fs['pnl']['net_profit']['pct'], 1e-6);
        $this->assertEqualsWithDelta(3800, $fs['pnl']['net_profit']['compare'], 1e-6);

        // a line of this year only: compare 0, no %
        $cost = array_column($fs['pnl']['sections']['cost']['rows'], null, 'key');
        $this->assertSame(0.0, $cost['purchase_gold']['compare']);
        $this->assertNull($cost['purchase_gold']['change_pct']);

        $this->assertEqualsWithDelta(54050, $fs['cash_flow']['net_change']['compare'], 1e-6);
        $this->assertEqualsWithDelta(64050, $fs['cash_flow']['cash_end']['compare'], 1e-6);
        $this->assertEqualsWithDelta(64300, array_column($fs['equity']['rows'], null, 'key')['end']['compare'], 1e-6);
        $this->assertTrue($fs['comparison']['checks']['all']);
        $this->assertNull($fs['comparison']['pnl']['net_profit']['compare']);

        // a line of the other period only shows at 0 in this one
        $jan = $this->build('2026-01-01', '2026-01-31', 'previous_year');
        $financing = array_column($jan['cash_flow']['sections']['financing']['rows'], null, 'key');
        $this->assertSame(0.0, $financing['shareholders']['amount']);
        $this->assertEqualsWithDelta(50000, $financing['shareholders']['compare'], 1e-6);
    }

    public function test_periods_and_options(): void
    {
        $this->assertSame(['2025-12-01', '2025-12-31'], FinancialStatementsService::comparisonRange('2026-01-01', '2026-01-31', 'previous_period'));
        $this->assertSame(['2023-02-28', '2023-03-31'], FinancialStatementsService::comparisonRange('2024-02-29', '2024-03-31', 'previous_year'));
        $this->assertNull(FinancialStatementsService::comparisonRange('2026-01-01', '2026-01-31', 'none'));
        $this->assertArrayHasKey('previous_year', FinancialStatementsService::compareOptions());

        $fs = $this->build(null, '03/12/2026');
        $this->assertSame(['2026-01-01', '2026-12-03'], [$fs['from'], $fs['to']]);
        $this->assertSame('01/01/2026 – 03/12/2026', $fs['period']['label']);
        $this->assertNull($fs['comparison']);
        $this->assertNull($fs['pnl']['net_profit']['compare']);
        $this->assertNull($fs['pnl']['net_profit']['pct']);
    }

    // ------------------------------------------------------------------ helpers

    private function build(?string $from, ?string $to, string $compare = 'none', bool $pct = false): array
    {
        BalanceCache::flush();

        return app(FinancialStatementsService::class)->build($from, $to, $this->branch, $compare, $pct);
    }

    /** @return array<string, float> key => amount */
    private function byKey(array $rows): array
    {
        $out = array_column($rows, 'amount', 'key');
        ksort($out);

        return $out;
    }

    /** @return array<string, float> label (key for the system lines without a stable label) => amount */
    private function operatingLines(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[str_starts_with($row['key'], 'stock_') ? $row['key'] : $row['label']] = $row['amount'];
        }

        return $out;
    }

    private function party(string $name, int $type, float $opening = 0, int $creditDebit = 0): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'FS-'.md5($name), 'type' => $type, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => $opening, 'currency_opening_creditdebit' => $creditDebit]);
    }

    private function document(string $table, string $typeColumn, string $date, int $party, float $subtotal, float $making, float $vat): void
    {
        $this->row($table, [
            $typeColumn => 2, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'subtotalmaking' => $making, 'totalmaking' => $making, 'vat' => $vat,
            'total' => $subtotal + $vat, 'branch' => $this->branch,
        ]);
    }

    private function cashVoucher(string $date, int $type, int $party, float $amount): void
    {
        $this->row('tbl_transaction_currency', ['type' => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'bank_account' => $this->cash, 'amount' => $amount, 'branch' => $this->branch]);
    }

    private function journal(string $date, int $from, int $fromParty, int $to, int $toParty, float $amount): void
    {
        $this->row('tbl_journal', ['date' => $date, 'from_account' => $from, 'from_party' => $fromParty, 'to_account' => $to, 'to_party' => $toParty, 'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'branch' => $this->branch]);
    }
}
