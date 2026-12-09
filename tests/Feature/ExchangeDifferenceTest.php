<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\Received;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Transaction-specific exchange rates (tbl_transaction_currency.exchangerate): a currency
 * payment / receipt settles the party at its own rate — the settled document's rate when it is
 * allocated (invoiceidpaid / billidpaid), its stored rate otherwise — while the bank side stays
 * at today's rate and the difference is Exchange Difference. A row saved before the rate was kept
 * (NULL) keeps the legacy behaviour, today's rate everywhere. The Daily Report converts each
 * payment at its own rate too.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ExchangeDifferenceTest.php
 */
class ExchangeDifferenceTest extends TestCase
{
    use InsertsLegacyRows;

    /** Today's rate of the test currency, set back to this by every test that moves it. */
    private const RATE_NOW = 3.68;

    private const INVOICE_RATE = 3.6751;

    private const AMOUNT = 1000;

    private const DATE = '2026-03-05';

    private int $branch;

    private int $usd;

    private int $cash;

    private int $customer;

    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'XR Test Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'XRUSD', 'exchange_rate' => self::RATE_NOW, 'primary_currency' => 0]);
        $this->cash = $this->row('tbl_account', ['name' => 'XR Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->customer = $this->party('XR Customer', 1);
        $this->supplier = $this->party('XR Supplier', 2);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ tests

    public function test_an_allocated_receipt_settles_at_the_invoices_rate(): void
    {
        $invoice = $this->invoice(self::INVOICE_RATE);
        $this->receipt(self::INVOICE_RATE, $invoice);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        // invoice 1,000 USD at 3.6751: Dr party 3,675.10 / Cr Sales — Making; the receipt clears the
        // party at the same rate while the bank took 1,000 × 3.68 — the 4.90 is a gain (Credit)
        $this->assertEqualsWithDelta(0, $lines['XR Customer'], 1e-6);
        $this->assertEqualsWithDelta(-4.90, $lines['Exchange Difference'], 1e-6);
        $this->assertEqualsWithDelta(self::AMOUNT * self::RATE_NOW, $lines['XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(-self::AMOUNT * self::INVOICE_RATE, $lines['Sales — Making'], 1e-6);
    }

    public function test_an_allocated_receipt_at_another_rate_splits_realized_and_unrealized(): void
    {
        $invoice = $this->invoice(self::INVOICE_RATE);
        $this->receipt(3.67, $invoice);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(0, $lines['XR Customer'], 1e-6);
        // the same −4.90 in total: realized 1,000×(3.67−3.6751) = a 5.10 loss (Debit) and the
        // unrealized 1,000×(3.68−3.67) = a 10.00 gain (Credit)
        $this->assertEqualsWithDelta(-4.90, $lines['Exchange Difference'], 1e-6);

        $ledger = app(TrialBalanceService::class)->ledger(null, '2026-12-31', $this->branch);
        $account = collect($ledger['accounts'])->firstWhere('name', 'Exchange Difference');
        $this->assertNotNull($account);
        $this->assertCount(2, $account['lines']);
        $this->assertEqualsWithDelta(5.10, array_sum(array_column($account['lines'], 'debit')), 1e-6);
        $this->assertEqualsWithDelta(10.00, array_sum(array_column($account['lines'], 'credit')), 1e-6);
    }

    public function test_an_allocated_payment_settles_at_the_bills_rate(): void
    {
        $bill = $this->row('tbl_bill', [
            'billtype' => 1, 'date' => self::DATE, 'party' => $this->supplier, 'currency' => $this->usd, 'exchangerate' => 3.67,
            'subtotalmaking' => self::AMOUNT, 'totalmaking' => self::AMOUNT, 'branch' => $this->branch,
        ]);
        // the payment's own rate agrees with the bill's; today's rate moved up, a 10.00 loss (Debit)
        $this->payment(3.67, $bill);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(0, $lines['XR Supplier'], 1e-6);
        $this->assertEqualsWithDelta(10.00, $lines['Exchange Difference'], 1e-6);
        $this->assertEqualsWithDelta(-self::AMOUNT * self::RATE_NOW, $lines['XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(self::AMOUNT * 3.67, $lines['Purchases — Making'], 1e-6);
    }

    public function test_a_stored_rate_payment_differs_from_a_null_one_by_the_rate_movement(): void
    {
        $this->payment(3.67);
        $this->payment(null);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        // the NULL one is the legacy behaviour exactly: the party at today's rate, no difference;
        // the stored one moves the party by 1,000×(3.68−3.67) = 10.00 less, which lands on
        // Exchange Difference
        $this->assertEqualsWithDelta(self::AMOUNT * self::RATE_NOW + self::AMOUNT * 3.67, $lines['XR Supplier'], 1e-6);
        $this->assertEqualsWithDelta(-2 * self::AMOUNT * self::RATE_NOW, $lines['XR Cash'], 1e-6);
        $this->assertEqualsWithDelta(10.00, $lines['Exchange Difference'], 1e-6);
    }

    public function test_a_null_rate_payment_follows_todays_rate(): void
    {
        $this->payment(null);

        $lines = $this->lines($this->build());
        $this->assertEqualsWithDelta(self::AMOUNT * self::RATE_NOW, $lines['XR Supplier'], 1e-6);
        $this->assertEqualsWithDelta(0, $lines['Exchange Difference'], 1e-6);

        DB::table('tbl_currency')->where('id', $this->usd)->update(['exchange_rate' => 3.70]);

        $lines = $this->lines($this->build());
        $this->assertEqualsWithDelta(self::AMOUNT * 3.70, $lines['XR Supplier'], 1e-6);
        $this->assertEqualsWithDelta(0, $lines['Exchange Difference'], 1e-6);
    }

    public function test_a_p2p_transaction_uses_its_stored_rate(): void
    {
        // the customer hands 1,000 USD (stored rate 3.67, today 3.68) to an AED party, counted as
        // 3,650 AED on its side: From at the stored rate, the rest Exchange Difference
        $aedParty = $this->row('tbl_party', ['party_name' => 'XR Agent', 'contact_number' => 'XR-agent', 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->row('tbl_transaction_currency', [
            'type' => 2, 'date' => self::DATE, 'party' => $this->customer, 'to_party' => $aedParty,
            'currency' => $this->usd, 'exchangerate' => 3.67, 'amount' => self::AMOUNT, 'to_amount' => 3650,
            'bank_account' => 0, 'branch' => $this->branch,
        ]);

        $tb = $this->build();

        $this->assertTrue($tb['balanced']);
        $lines = $this->lines($tb);
        $this->assertEqualsWithDelta(-self::AMOUNT * 3.67, $lines['XR Customer'], 1e-6);
        $this->assertEqualsWithDelta(3650, $lines['XR Agent'], 1e-6);
        $this->assertEqualsWithDelta(20.00, $lines['Exchange Difference'], 1e-6);
    }

    public function test_the_daily_report_converts_each_payment_at_its_own_rate(): void
    {
        $date = '2026-06-15';
        $this->receipt(3.67, 0, $date);
        $this->receipt(null, 0, $date);

        $rows = Received::rows([$date, $date], $this->branch);

        $total = end($rows);
        $this->assertTrue($total['_total']);
        // 1,000 USD at the stored 3.67 + 1,000 USD (NULL rate) at today's 3.68
        $this->assertStringContainsString(number_format(3670 + 3680, (int) cfg('amount_accuracy')), $total['amount']);
    }

    // ------------------------------------------------------------------ data

    private function party(string $name, int $type): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'XR-'.md5($name), 'type' => $type, 'currency' => $this->usd, 'branch' => $this->branch]);
    }

    /** An Unfix invoice of 1,000 USD (making only), so its whole total moves the party. */
    private function invoice(float $rate): int
    {
        return $this->row('tbl_invoice', [
            'invoicetype' => 1, 'date' => '2026-03-01', 'party' => $this->customer, 'currency' => $this->usd, 'exchangerate' => $rate,
            'subtotalmaking' => self::AMOUNT, 'totalmaking' => self::AMOUNT, 'branch' => $this->branch,
        ]);
    }

    private function receipt(?float $rate, int $invoiceId = 0, string $date = self::DATE): int
    {
        return $this->currencyTransaction(2, $this->customer, $rate, $invoiceId, 0, $date);
    }

    private function payment(?float $rate, int $billId = 0): int
    {
        return $this->currencyTransaction(1, $this->supplier, $rate, 0, $billId, self::DATE);
    }

    private function currencyTransaction(int $type, int $party, ?float $rate, int $invoiceId, int $billId, string $date): int
    {
        return $this->row('tbl_transaction_currency', [
            'type' => $type, 'date' => $date, 'party' => $party, 'currency' => $this->usd, 'exchangerate' => $rate,
            'bank_account' => $this->cash, 'amount' => self::AMOUNT, 'method' => 1,
            'invoiceidpaid' => $invoiceId, 'billidpaid' => $billId, 'branch' => $this->branch,
        ]);
    }

    // ------------------------------------------------------------------ helpers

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
