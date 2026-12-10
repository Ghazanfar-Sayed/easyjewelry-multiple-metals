<?php

namespace Tests\Feature;

use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Cross-currency bank transfers keep their own exchange rate (tbl_bank_transfer.exchangerate,
 * to_amount = amount × exchangerate): a transfer to / from the base currency posts both legs at the
 * base side's amount, what the foreign money cost. The foreign account is then revalued to its
 * balance × today's rate (TrialBalanceService::revalue(), QuickBooks' home currency adjustment), the
 * gain or loss on the currency held going to Exchange Difference — so the Trial Balance agrees with
 * the Account Statement and the Balance Sheet, and an account whose money has all gone is 0 AED.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BankTransferExchangeRateTest.php
 */
class BankTransferExchangeRateTest extends TestCase
{
    use InsertsLegacyRows;

    /** Today's rate of the test currency. */
    private const RATE_NOW = 3.68;

    private const DATE = '2026-03-05';

    private int $branch;

    private int $usd;

    private int $cash;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'BT XR Test Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'BTXRUSD', 'exchange_rate' => self::RATE_NOW, 'primary_currency' => 0]);
        $this->cash = $this->row('tbl_account', ['name' => 'BT XR Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->bank = $this->row('tbl_account', ['name' => 'BT XR USD Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => $this->usd, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ tests

    public function test_a_transfer_from_the_base_currency_is_revalued_to_todays_rate(): void
    {
        // 1,000 AED out of Cash, 2,000 USD into the bank, at the stored rate 2 (today: 3.68)
        $this->transfer($this->cash, $this->bank, 1000, 2000, 2);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-1000, $lines['BT XR Cash'], 1e-6);
        // the 2,000 USD held are worth 7,360 AED today: 6,360 unrealized gain
        $this->assertEqualsWithDelta(2000 * self::RATE_NOW, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(1000 - 2000 * self::RATE_NOW, $lines['Exchange Difference'], 1e-6);
    }

    public function test_a_transfer_to_the_base_currency_is_revalued_to_todays_rate(): void
    {
        // 2,000 USD out of the bank, 1,000 AED into Cash, at the stored rate 0.5 (today: 3.68)
        $this->transfer($this->bank, $this->cash, 2000, 1000, 0.5);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(1000, $lines['BT XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(-2000 * self::RATE_NOW, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(2000 * self::RATE_NOW - 1000, $lines['Exchange Difference'], 1e-6);
    }

    public function test_an_account_whose_currency_has_all_gone_shows_zero(): void
    {
        // buy 1,000 USD for 3,700 AED, then pay all of it to a USD supplier at 3.70 (today: 3.68)
        $this->transfer($this->cash, $this->bank, 3700, 1000, 1000 / 3700);
        $supplier = $this->row('tbl_party', ['party_name' => 'BT XR Supplier', 'contact_number' => 'BTXR-1', 'type' => 2, 'currency' => $this->usd, 'branch' => $this->branch]);
        $this->row('tbl_transaction_currency', [
            'type' => 1, 'date' => self::DATE, 'party' => $supplier, 'currency' => $this->usd, 'exchangerate' => 3.70,
            'bank_account' => $this->bank, 'amount' => 1000, 'method' => 1, 'invoiceidpaid' => 0, 'billidpaid' => 0, 'branch' => $this->branch,
        ]);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-3700, $lines['BT XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(3700, $lines['BT XR Supplier'], 1e-6);
        // bought and spent at 3.70: no money left, no AED left, no gain or loss
        $this->assertEqualsWithDelta(0, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(0, $lines['Exchange Difference'], 1e-6);
    }

    public function test_the_trial_balance_agrees_with_the_account_statement(): void
    {
        $this->transfer($this->cash, $this->bank, 1000, 2000, 2);
        $this->transfer($this->bank, $this->cash, 500, 1840, 3.68);

        $lines = $this->lines($this->build());

        $this->assertEqualsWithDelta((float) fetchaccountbal($this->bank)[1] * self::RATE_NOW, $lines['BT XR USD Bank'], 1e-6);
    }

    public function test_the_general_ledger_shows_the_cost_and_the_revaluation(): void
    {
        $this->transfer($this->cash, $this->bank, 1000, 2000, 2);

        $ledger = app(TrialBalanceService::class)->ledger(null, '2026-12-31', $this->branch);

        $this->assertTrue($ledger['balanced']);
        $bank = collect($ledger['accounts'])->firstWhere('name', 'BT XR USD Bank');
        $byLabel = collect($bank['lines'])->groupBy('source_type')->map(fn ($lines) => $lines->sum('debit') - $lines->sum('credit'));
        $this->assertEqualsWithDelta(1000, $byLabel['Bank Transfer'], 1e-6);
        $this->assertEqualsWithDelta(2000 * self::RATE_NOW - 1000, $byLabel['Revaluation'], 1e-6);
        $this->assertEqualsWithDelta(2000 * self::RATE_NOW, $bank['closing'], 1e-6);
    }

    // ------------------------------------------------------------------ helpers

    private function transfer(int $from, int $to, float $amount, float $toAmount, float $rate): int
    {
        return $this->row('tbl_bank_transfer', [
            'date' => self::DATE, 'from_bank_account' => $from, 'to_bank_account' => $to,
            'amount' => $amount, 'to_amount' => $toAmount, 'exchangerate' => $rate, 'branch' => $this->branch,
        ]);
    }

    private function build(): array
    {
        BalanceCache::flush();

        return app(TrialBalanceService::class)->build(null, '2026-12-31', $this->branch, true, true);
    }

    /** @return array<string, float> label => signed amount (Debit positive) */
    private function lines(array $tb): array
    {
        $lines = [];
        foreach ($tb['rows'] as $row) {
            $lines[$row['label']] = ($row['debit'] ?? 0) - ($row['credit'] ?? 0);
        }

        return $lines;
    }
}
