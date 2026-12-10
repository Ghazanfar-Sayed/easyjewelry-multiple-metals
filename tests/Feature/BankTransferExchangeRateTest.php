<?php

namespace Tests\Feature;

use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Cross-currency bank transfers keep their own exchange rate (tbl_bank_transfer.exchangerate,
 * to_amount = amount × exchangerate): a transfer to / from the base currency posts both legs at
 * the base side's amount, the true home value, so no Exchange Difference arises. A transfer saved
 * before the rate was kept (0) keeps the legacy behaviour — both legs at today's rate, the gap
 * Exchange Difference.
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

    public function test_a_transfer_from_the_base_currency_posts_both_legs_at_the_home_value(): void
    {
        // 1,000 AED out of Cash, 2,000 USD into the bank, at the stored rate 2 (today: 3.68)
        $this->transfer($this->cash, $this->bank, 1000, 2000, 2);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-1000, $lines['BT XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(1000, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(0, $lines['Exchange Difference'], 1e-6);
    }

    public function test_a_transfer_to_the_base_currency_posts_both_legs_at_the_home_value(): void
    {
        // 2,000 USD out of the bank, 1,000 AED into Cash, at the stored rate 0.5 (today: 3.68)
        $this->transfer($this->bank, $this->cash, 2000, 1000, 0.5);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-1000, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(1000, $lines['BT XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(0, $lines['Exchange Difference'], 1e-6);
    }

    public function test_a_zero_rate_transfer_keeps_todays_rate_and_the_plug(): void
    {
        // saved before the rate was kept: 1,000 AED -> 2,000 USD, both legs at today's rate
        $this->transfer($this->cash, $this->bank, 1000, 2000, 0);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-1000, $lines['BT XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(2000 * self::RATE_NOW, $lines['BT XR USD Bank'], 1e-6);
        $this->assertEqualsWithDelta(1000 - 2000 * self::RATE_NOW, $lines['Exchange Difference'], 1e-6);
    }

    public function test_the_general_ledger_posts_the_same_home_value(): void
    {
        $this->transfer($this->cash, $this->bank, 1000, 2000, 2);

        $ledger = app(TrialBalanceService::class)->ledger(null, '2026-12-31', $this->branch);

        $this->assertTrue($ledger['balanced']);
        $cash = collect($ledger['accounts'])->firstWhere('name', 'BT XR Cash');
        $bank = collect($ledger['accounts'])->firstWhere('name', 'BT XR USD Bank');
        $this->assertEqualsWithDelta(1000, array_sum(array_column($cash['lines'], 'credit')), 1e-6);
        $this->assertEqualsWithDelta(1000, array_sum(array_column($bank['lines'], 'debit')), 1e-6);
        $this->assertNull(collect($ledger['accounts'])->firstWhere('name', 'Exchange Difference'));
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
