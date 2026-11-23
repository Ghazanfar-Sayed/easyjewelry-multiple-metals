<?php

namespace Tests\Unit;

use App\Services\CorporateTaxService;
use PHPUnit\Framework\TestCase;

/**
 * The UAE Corporate Tax maths (CorporateTaxService::calculate() / period()), without the database.
 * The Corporate Tax expense add-back read from the books is in Tests\Feature\CorporateTaxPostingTest.
 *
 *   vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/CorporateTaxServiceTest.php
 */
class CorporateTaxServiceTest extends TestCase
{
    /** A tax year ending 31/12/2027 (no Small Business Relief) unless the test says otherwise. */
    private function ct(array $in): array
    {
        return CorporateTaxService::calculate($in + ['period_to' => '2027-12-31', 'revenue' => 5000000, 'accounting_profit' => 0]);
    }

    public function test_a_profit_under_the_zero_band_owes_nothing(): void
    {
        $ct = $this->ct(['accounting_profit' => 375000]);
        $this->assertSame(375000.0, $ct['taxable_income']);
        $this->assertSame(0.0, $ct['ct_due']);

        $this->assertSame(0.0, $this->ct(['accounting_profit' => 200000])['ct_due']);
        $this->assertSame(0.0, $this->ct(['accounting_profit' => -50000])['ct_due']);
    }

    public function test_nine_percent_above_375000(): void
    {
        $ct = $this->ct(['accounting_profit' => 500000]);
        $this->assertSame(500000.0, $ct['taxable_income']);
        $this->assertSame(125000.0, $ct['taxable_above_band']);
        $this->assertSame(11250.0, $ct['ct_due']);
    }

    public function test_add_back_and_deduction_lines(): void
    {
        $ct = $this->ct([
            'accounting_profit' => 400000,
            'addbacks' => [
                ['description' => 'Entertainment (50%)', 'amount' => 30000],
                ['description' => 'Fines and penalties', 'amount' => '20,000'],
                ['description' => '', 'amount' => ''], // an empty line is dropped
            ],
            'deductions' => [['description' => 'Dividends received (exempt)', 'amount' => 25000]],
        ]);

        $this->assertCount(2, $ct['addbacks']);
        $this->assertSame(50000.0, $ct['addbacks_total']);
        $this->assertSame(25000.0, $ct['deductions_total']);
        $this->assertSame(425000.0, $ct['taxable_income']);
        $this->assertSame(4500.0, $ct['ct_due']);
    }

    public function test_loss_relief_is_capped_at_75_percent(): void
    {
        // 1,000,000 b/f against 800,000: only 600,000 (75%) is relieved
        $ct = $this->ct(['accounting_profit' => 800000, 'losses_bf' => 1000000]);
        $this->assertSame(600000.0, $ct['loss_relief']);
        $this->assertSame(200000.0, $ct['taxable_income']);
        $this->assertSame(0.0, $ct['ct_due']);
        $this->assertSame(400000.0, $ct['losses_cf']);

        // fewer losses than the cap: all of them are used
        $ct = $this->ct(['accounting_profit' => 800000, 'losses_bf' => 100000]);
        $this->assertSame(100000.0, $ct['loss_relief']);
        $this->assertSame(700000.0, $ct['taxable_income']);
        $this->assertSame(29250.0, $ct['ct_due']);

        // a loss year uses none and adds its loss
        $ct = $this->ct(['accounting_profit' => -50000, 'losses_bf' => 100000]);
        $this->assertSame(0.0, $ct['loss_relief']);
        $this->assertSame(150000.0, $ct['losses_cf']);
    }

    public function test_small_business_relief_elected_and_eligible_is_nil(): void
    {
        $ct = CorporateTaxService::calculate(['period_to' => '2025-12-31', 'revenue' => 2900000, 'accounting_profit' => 900000, 'sbr_elected' => true]);
        $this->assertTrue($ct['sbr_available_for_period']);
        $this->assertTrue($ct['sbr_eligible']);
        $this->assertTrue($ct['sbr_applied']);
        $this->assertSame(0.0, $ct['taxable_income']);
        $this->assertSame(0.0, $ct['ct_due']);

        // eligible but not elected: taxed as usual
        $ct = CorporateTaxService::calculate(['period_to' => '2025-12-31', 'revenue' => 2900000, 'accounting_profit' => 900000]);
        $this->assertTrue($ct['sbr_eligible']);
        $this->assertFalse($ct['sbr_applied']);
        $this->assertSame(47250.0, $ct['ct_due']);
    }

    public function test_small_business_relief_is_not_available_for_a_period_ending_in_2027(): void
    {
        $ct = CorporateTaxService::calculate(['period_to' => '2027-06-30', 'revenue' => 1000000, 'accounting_profit' => 900000, 'sbr_elected' => true]);
        $this->assertFalse($ct['sbr_available_for_period']);
        $this->assertFalse($ct['sbr_eligible']);
        $this->assertFalse($ct['sbr_applied']);
        $this->assertStringStartsWith(CorporateTaxService::SBR_NOT_AVAILABLE, $ct['sbr_reason']);
        $this->assertSame(47250.0, $ct['ct_due']);

        // the last period that qualifies ends 31/12/2026
        $this->assertTrue(CorporateTaxService::calculate(['period_to' => '2026-12-31', 'revenue' => 1000000, 'accounting_profit' => 0])['sbr_available_for_period']);
    }

    public function test_revenue_above_three_million_is_not_eligible(): void
    {
        $ct = CorporateTaxService::calculate(['period_to' => '2025-12-31', 'revenue' => 3000000.01, 'accounting_profit' => 900000, 'sbr_elected' => true]);
        $this->assertTrue($ct['sbr_available_for_period']);
        $this->assertFalse($ct['sbr_eligible']);
        $this->assertFalse($ct['sbr_applied']);
        $this->assertSame(47250.0, $ct['ct_due']);

        // exactly the limit qualifies
        $this->assertTrue(CorporateTaxService::calculate(['period_to' => '2025-12-31', 'revenue' => 3000000, 'accounting_profit' => 0])['sbr_eligible']);
    }

    public function test_the_ct_expense_add_back_cancels_the_provision(): void
    {
        // before posting: 500,000 profit; after posting 11,250: 488,750 profit + 11,250 add-back
        $before = $this->ct(['accounting_profit' => 500000]);
        $after = $this->ct(['accounting_profit' => 500000 - $before['ct_due'], 'ct_expense_addback' => $before['ct_due']]);
        $this->assertSame(11250.0, $after['ct_expense_addback']);
        $this->assertSame($before['taxable_income'], $after['taxable_income']);
        $this->assertSame($before['ct_due'], $after['ct_due']);
    }

    public function test_the_tax_period_follows_the_start_month(): void
    {
        $service = new CorporateTaxService;
        $this->assertSame(['2026-01-01', '2026-12-31'], $service->period(2026, 1));
        $this->assertSame(['2025-07-01', '2026-06-30'], $service->period(2026, 7));
        $this->assertSame(['2027-04-01', '2028-03-31'], $service->period(2028, 4));
        $this->assertSame(['2023-03-01', '2024-02-29'], $service->period(2024, 3)); // leap year
    }
}
