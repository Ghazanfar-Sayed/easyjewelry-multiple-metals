<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\TrialBalance;
use App\Models\PartyType;
use App\Models\User;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\DateMacro;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Trial Balance on a branch of its own, with one of every document the report reads: openings,
 * a partner's capital journal, Fix and Unfix invoices, a bill, receipts, payments, a VAT payment,
 * scheme instalments, a cheque with VAT, two bank transfers into a USD account, fixings, a closed
 * position, a loan with its repayments and journals between accounts.
 *
 * Every figure below is worked out by hand from those documents; on top of that every account and
 * party line must agree with fetchaccountbal() / fetchpartbal(), so a line always matches the
 * statement it links to.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TrialBalanceTest.php
 */
class TrialBalanceTest extends TestCase
{
    private const USD_RATE = 3.6725;

    private int $branch;

    private int $usd;

    /** @var array<string, int> */
    private array $account = [];

    /** @var array<string, int> */
    private array $party = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'TB Test Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'TBUSD', 'exchange_rate' => self::USD_RATE, 'primary_currency' => 0]);

        $this->account = [
            'cash' => $this->newAccount('TB Cash', 1, 1, 10000),
            'usd' => $this->newAccount('TB USD Bank', 1, $this->usd),
            'rent' => $this->newAccount('TB Rent', 2),
            'other' => $this->newAccount('TB Commission Income', 4),
            'idle' => $this->newAccount('TB Idle Asset', 6),
        ];

        $this->party = [
            'partner' => $this->newParty('TB Partner', PartyType::partnerIds()[0]),
            // a debit opening of 1,000 (creditdebit 1) and a credit one of 500 (creditdebit 0)
            'customer' => $this->newParty('TB Customer', 1, 1000, 1),
            'supplier' => $this->newParty('TB Supplier', 2, 500, 0),
        ];

        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ tests

    public function test_every_line_of_the_year_is_worked_out_from_the_documents(): void
    {
        $lines = $this->lines($this->build('2026-01-01', '2026-12-31'));

        $this->assertEqualsWithDelta([
            // balance sheet: as of 31 Dec
            'TB Cash' => 10000 + 100000 + 5000 + 300 + 400 - 3000 - 200 - 1050 - 3672.50 - 3700 - 2000 + 500 + 50 - 100 + 250,
            'TB USD Bank' => 2 * 1000 * self::USD_RATE,
            'Parties — Retail' => 1000 + 10499.50 + 2100 - 5000 - 400 + 2000,
            'Parties — Business' => -500 - 8025 + 3000 - 1500 - 7348 + 7384.74,
            'Loans to Customers' => 2000 - 500,
            'VAT Payable' => -(500 + 100) + 25 + 50 + 200,
            'Scheme Deposits' => -300,
            'TB Partner' => -100000,
            'Opening Balance Equity' => -(10000 + 1000 - 500),
            // income and expense: the year
            'Sales — Gold' => -9000,
            'Sales — Making' => -(1000 + 2000),
            'Metal Fixing — Sell' => -2000,
            'Purchases — Gold' => 7500,
            'Purchases — Making' => 500,
            'Metal Fixing — Buy' => 1500,
            'Gold Positions' => 7348 - 7384.74,
            'TB Rent' => 1000 + 100,
            'TB Commission Income' => -250,
            'Loan Interest Income' => -50,
            'Round Off' => 0.50,
            'Exchange Difference' => 3672.50 + 3700 - 2 * 1000 * self::USD_RATE,
        ], $lines, 1e-6);
    }

    public function test_debits_always_equal_credits(): void
    {
        foreach ([[null, null], ['2026-01-01', '2026-12-31'], ['2026-04-01', '2026-04-30'], [null, '2026-03-05'], ['2026-03-06', null]] as [$from, $to]) {
            foreach ([false, true] as $detail) {
                $tb = $this->build($from, $to, $detail);

                $this->assertTrue($tb['balanced'], "out of balance for {$from}..{$to}");
                $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 1e-6);
            }
        }
    }

    public function test_account_and_party_lines_match_their_statements(): void
    {
        $tb = $this->build(null, '2026-12-31', true);

        $checked = 0;
        foreach ($tb['rows'] as $row) {
            [$kind, $id] = $row['link'];
            $amount = ($row['debit'] ?? 0) - ($row['credit'] ?? 0);

            if ($kind === 'account') {
                [, $balance, $currency] = fetchaccountbal($id, null, '2026-12-31');
                $rate = (int) $currency === $this->usd ? self::USD_RATE : 1.0;
                // the sheet keeps VAT on its own line, the account statement leaves it on the expense
                $vat = (float) DB::table('tbl_expense')->where('bank_account', $id)->sum('vat');
                $this->assertEqualsWithDelta($balance * $rate - $vat, $amount, 1e-6, $row['label']);
                $checked++;
            } elseif ($kind === 'party') {
                $this->assertEqualsWithDelta((float) fetchpartbal($id, '2026-12-31')[2], $amount, 1e-6, $row['label']);
                $checked++;
            }
        }

        $this->assertSame(7, $checked);
    }

    public function test_income_and_expense_before_the_from_date_are_retained_earnings(): void
    {
        $lines = $this->lines($this->build('2026-04-01', '2026-12-31'));

        // January – March: sales 9,000 + 3,000, round off 0.50, purchases 7,500 + 500
        $this->assertEqualsWithDelta(-(9000 + 3000 - 0.50 - 7500 - 500), $lines['Retained Earnings'], 1e-6);
        $this->assertArrayNotHasKey('Sales — Gold', $lines);
        $this->assertArrayNotHasKey('Purchases — Gold', $lines);

        // April onwards still shows on its own lines, the balance sheet does not move
        $this->assertEqualsWithDelta(1100, $lines['TB Rent'], 1e-6);
        $this->assertEqualsWithDelta(-2000, $lines['Metal Fixing — Sell'], 1e-6);
        $this->assertEqualsWithDelta(-100000, $lines['TB Partner'], 1e-6);
    }

    public function test_nothing_after_the_to_date_is_read(): void
    {
        $lines = $this->lines($this->build(null, '2026-01-31'));

        $this->assertEqualsWithDelta([
            'TB Cash' => 110000,
            'Parties — Retail' => 1000,
            'Parties — Business' => -500,
            'TB Partner' => -100000,
            'Opening Balance Equity' => -10500,
        ], $lines, 1e-6);
    }

    public function test_another_branch_never_sees_this_one(): void
    {
        $other = (int) DB::table('tbl_branch')->where('id', '!=', $this->branch)->value('id');
        $tb = app(TrialBalanceService::class)->build(null, '2026-12-31', $other, true, true);

        $labels = array_column($tb['rows'], 'label');
        $this->assertNotContains('TB Cash', $labels);
        $this->assertNotContains('TB Partner', $labels);
        $this->assertTrue($tb['balanced']);
    }

    public function test_zero_lines_only_show_when_asked(): void
    {
        $this->assertNotContains('TB Idle Asset', array_column($this->build(null, '2026-12-31')['rows'], 'label'));

        $tb = app(TrialBalanceService::class)->build(null, '2026-12-31', $this->branch, false, true);
        $labels = array_column($tb['rows'], 'label');
        $this->assertContains('TB Idle Asset', $labels);
        $this->assertContains('Suspense (entries with a missing account)', $labels);
        $this->assertTrue($tb['balanced']);
    }

    public function test_the_dates_list_works_out_the_quickbooks_ranges(): void
    {
        $today = Carbon::parse('2026-10-26'); // a Monday

        $expected = [
            'all' => [null, null],
            'today' => ['2026-10-26', '2026-10-26'],
            'this_week' => ['2026-10-26', '2026-11-01'],
            'this_week_to_date' => ['2026-10-26', '2026-10-26'],
            'this_month' => ['2026-10-01', '2026-10-31'],
            'this_month_to_date' => ['2026-10-01', '2026-10-26'],
            'this_fiscal_quarter' => ['2026-10-01', '2026-12-31'],
            'this_fiscal_quarter_to_date' => ['2026-10-01', '2026-10-26'],
            'this_fiscal_year' => ['2026-01-01', '2026-12-31'],
            'this_fiscal_year_to_date' => ['2026-01-01', '2026-10-26'],
            'yesterday' => ['2026-10-25', '2026-10-25'],
            'last_week' => ['2026-10-19', '2026-10-25'],
            'last_week_to_date' => ['2026-10-19', '2026-10-19'],
            'last_month' => ['2026-09-01', '2026-09-30'],
            'last_month_to_date' => ['2026-09-01', '2026-09-26'],
            'last_fiscal_quarter' => ['2026-07-01', '2026-09-30'],
            'last_fiscal_quarter_to_date' => ['2026-07-01', '2026-07-26'],
            'last_fiscal_year' => ['2025-01-01', '2025-12-31'],
            'last_fiscal_year_to_date' => ['2025-01-01', '2025-10-26'],
            'next_week' => ['2026-11-02', '2026-11-08'],
            'next_4_weeks' => ['2026-11-02', '2026-11-29'],
            'next_month' => ['2026-11-01', '2026-11-30'],
            'next_fiscal_quarter' => ['2027-01-01', '2027-03-31'],
            'next_fiscal_year' => ['2027-01-01', '2027-12-31'],
            'custom' => ['2026-02-03', '2026-04-05'],
        ];

        $this->assertSame(array_keys(DateMacro::PRESETS), array_keys($expected));

        foreach ($expected as $macro => $range) {
            $this->assertSame($range, DateMacro::range($macro, '03/02/2026', '05/04/2026', $today), $macro);
        }

        // a month-to-date one month back never overflows into the next month
        $this->assertSame(['2026-02-01', '2026-02-28'], DateMacro::range('last_month_to_date', null, null, Carbon::parse('2026-03-31')));

        $this->assertSame('custom', DateMacro::fromRequest(null, '01/01/2026'));
        $this->assertSame(DateMacro::DEFAULT, DateMacro::fromRequest(null));
        $this->assertSame(DateMacro::DEFAULT, DateMacro::fromRequest('not-a-preset'));
    }

    public function test_the_classic_page_renders_the_sheet(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->get('/trialbalance?dates=custom&fromdate=01/01/2026&todate=31/12/2026&branch='.$this->branch)
            ->assertOk()
            ->assertSee('Trial Balance')
            ->assertSee('1 Jan 2026 – 31 Dec 2026')
            ->assertSee('31 Dec 26')
            ->assertSee('TB Partner')
            ->assertSee('Sales — Gold')
            ->assertSee('accountstatement?id='.$this->account['cash'], false)
            ->assertDontSee('Out of balance');
    }

    public function test_the_filament_page_fills_the_dates_from_the_list(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$from, $to] = DateMacro::range('last_fiscal_year');

        Livewire::actingAs($admin)
            ->test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => '2026-01-01', 'todate' => '2026-12-31', 'branch' => $this->branch]])
            ->assertOk()
            ->assertSee('Trial Balance')
            ->assertSee('TB Partner')
            ->assertSee('Metal Fixing — Sell')
            ->assertDontSee('Out of balance')
            ->set('filters.dates', 'last_fiscal_year')
            // a non-native DatePicker keeps 'Y-m-d H:i:s' (DateTimePicker::getInternalFormat())
            ->assertSet('filters.fromdate', fn ($state) => todbdate($state) === $from)
            ->assertSet('filters.todate', fn ($state) => todbdate($state) === $to)
            ->assertSee(date('d M y', strtotime($to)))
            ->set('filters.fromdate', '2026-02-01')
            ->assertSet('filters.dates', 'custom');
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        $cash = $this->account['cash'];
        $usdBank = $this->account['usd'];
        $customer = $this->party['customer'];
        $supplier = $this->party['supplier'];

        // the partner pays in capital
        $this->journal('2026-01-10', $this->party['partner'], 1, $cash, 0, 100000);

        // Fix invoice: 9,000 gold + 1,000 making, 500 VAT, rounded down by 0.50
        $this->document('tbl_invoice', 'invoicetype', '2026-02-01', $customer, 2, subtotal: 10000, making: 1000, vat: 500, roundoff: 0.50);
        // Unfix invoice: 2,000 making + 100 VAT
        $this->document('tbl_invoice', 'invoicetype', '2026-02-02', $customer, 1, making: 2000, totalmaking: 2100);
        // Fix bill: 7,500 gold + 500 making, 25 VAT
        $this->document('tbl_bill', 'billtype', '2026-03-01', $supplier, 2, subtotal: 8000, making: 500, vat: 25);

        $this->cash('2026-03-05', 2, $customer, $cash, 5000);
        $this->cash('2026-03-06', 1, $supplier, $cash, 3000);
        $this->cash('2026-03-07', 1, 0, $cash, 200); // VAT paid to the authority

        // two scheme instalments: one whose scheme detail is settled (status 1), one that is not
        $pending = $this->row('tbl_scheme_details', ['scheme_id' => 0, 'count_id' => 1, 'party' => $customer, 'status' => 0]);
        $settled = $this->row('tbl_scheme_details', ['scheme_id' => 0, 'count_id' => 2, 'party' => $customer, 'status' => 1]);
        $this->cash('2026-03-08', 2, $customer, $cash, 300, $pending);
        $this->cash('2026-03-08', 2, $customer, $cash, 400, $settled);

        // a cheque for the rent: 1,000 + 50 VAT
        $main = $this->row('tbl_expense_main', ['date' => '2026-04-01', 'expense_account' => $cash, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'branch' => $this->branch]);
        $this->row('tbl_expense', ['expense_id' => $main, 'date' => '2026-04-01', 'expense_account' => $cash, 'bank_account' => $this->account['rent'], 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050]);

        // 1,000 USD bought twice: once at the book rate, once 27.50 AED dearer
        $this->row('tbl_bank_transfer', ['date' => '2026-04-02', 'from_bank_account' => $cash, 'amount' => 3672.50, 'to_bank_account' => $usdBank, 'exchangerate' => self::USD_RATE, 'to_amount' => 1000, 'branch' => $this->branch]);
        $this->row('tbl_bank_transfer', ['date' => '2026-04-02', 'from_bank_account' => $cash, 'amount' => 3700, 'to_bank_account' => $usdBank, 'exchangerate' => 3.7, 'to_amount' => 1000, 'branch' => $this->branch]);

        $this->row('tbl_fix_metal', ['type' => 1, 'date' => '2026-04-03', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'pweight' => 5, 'amount' => 2000, 'branch' => $this->branch]);
        $this->row('tbl_fix_metal', ['type' => 0, 'date' => '2026-04-03', 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'pweight' => 4, 'amount' => 1500, 'branch' => $this->branch]);

        // a 1 oz buy position at 2,000 USD closed at 2,010
        $position = $this->row('tbl_position', ['type' => 1, 'party' => $supplier, 'date' => '2026-04-04', 'quantity' => 1, 'metalozrate' => 2000, 'quantityclosed' => 1]);
        $this->row('tbl_closed_position', ['positionid' => $position, 'date' => '2026-04-05', 'metalozrate' => 2010, 'quantity' => 1]);

        $loan = $this->row('tbl_loan', ['party' => $customer, 'date' => '2026-05-01', 'bank' => $cash, 'amount' => 2000, 'end_date' => '2026-12-31']);
        $this->row('tbl_loan_repayment', ['loan_id' => $loan, 'amount' => 500, 'date' => '2026-06-01', 'type' => 1, 'bank' => $cash]);
        $this->row('tbl_loan_repayment', ['loan_id' => $loan, 'amount' => 50, 'date' => '2026-06-01', 'type' => 2, 'bank' => $cash]);

        $this->journal('2026-05-02', $cash, 0, $this->account['rent'], 0, 100);
        $this->journal('2026-05-03', $this->account['other'], 0, $cash, 0, 250);
    }

    private function newAccount(string $name, int $type, int $currency = 1, float $opening = 0): int
    {
        return $this->row('tbl_account', ['name' => $name, 'type' => $type, 'parentcategory' => $type, 'currency' => $currency, 'branch' => $this->branch, 'currency_opening_balance' => $opening]);
    }

    private function newParty(string $name, int $type, float $opening = 0, int $creditDebit = 0): int
    {
        // contact_number is unique per branch
        return $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'TB-'.md5($name), 'type' => $type, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => $opening, 'currency_opening_creditdebit' => $creditDebit]);
    }

    private function document(string $table, string $typeColumn, string $date, int $party, int $type, float $subtotal = 0, float $making = 0, float $vat = 0, float $roundoff = 0, float $totalmaking = 0): void
    {
        $this->row($table, [
            $typeColumn => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'subtotalmaking' => $making, 'totalmaking' => $totalmaking ?: $making,
            'vat' => $vat, 'roundoff' => $roundoff, 'total' => $subtotal + $vat - $roundoff, 'branch' => $this->branch,
        ]);
    }

    private function cash(string $date, int $type, int $party, int $bank, float $amount, int $schemeDetail = 0): void
    {
        $this->row('tbl_transaction_currency', ['type' => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'bank_account' => $bank, 'amount' => $amount, 'schemedetailsidpaid' => $schemeDetail, 'branch' => $this->branch]);
    }

    private function journal(string $date, int $from, int $fromParty, int $to, int $toParty, float $amount): void
    {
        $this->row('tbl_journal', ['date' => $date, 'from_account' => $from, 'from_party' => $fromParty, 'to_account' => $to, 'to_party' => $toParty, 'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'branch' => $this->branch]);
    }

    /** Insert a row, giving every NOT NULL column without a default an empty value of its type. */
    private function row(string $table, array $values): int
    {
        $row = [];
        foreach (DB::select("show columns from {$table}") as $column) {
            // a few legacy tables (tbl_invoice) number their rows themselves
            if ($column->Field === 'id' && $column->Extra !== 'auto_increment') {
                $row['id'] = (int) DB::table($table)->max('id') + 1;
            } elseif ($column->Null === 'NO' && $column->Default === null && $column->Extra !== 'auto_increment') {
                $type = strtolower($column->Type);
                $row[$column->Field] = match (true) {
                    str_starts_with($type, 'datetime'), str_starts_with($type, 'timestamp') => '2026-01-01 00:00:00',
                    str_starts_with($type, 'date') => '2026-01-01',
                    (bool) preg_match('/int|decimal|double|float/', $type) => 0,
                    default => '',
                };
            }
        }

        return (int) DB::table($table)->insertGetId(array_merge($row, $values));
    }

    // ------------------------------------------------------------------ helpers

    private function build(?string $from, ?string $to, bool $detail = false): array
    {
        BalanceCache::flush();

        return app(TrialBalanceService::class)->build($from, $to, $this->branch, $detail);
    }

    /** @return array<string, float> label => signed amount (Debit positive) */
    private function lines(array $tb): array
    {
        $lines = [];
        foreach ($tb['rows'] as $row) {
            $lines[$row['label']] = ($row['debit'] ?? 0) - ($row['credit'] ?? 0);
        }
        ksort($lines);

        return $lines;
    }
}
