<?php

namespace Tests\Feature;

use App\Support\PurchaseFixingMath;
use App\Support\WeightUom;
use Tests\TestCase;

/**
 * The maths of a Purchase Fixing voucher (App\Support\PurchaseFixingMath + App\Support\WeightUom),
 * against the WinGold Next reference screenshot:
 *
 *   SILVER, 2,000 GMS, Metal Rate 46 USD @ 3.674 per OZ
 *     → 46 × 3.674 ÷ 31.1035 = 5.43360072 AED/g   → Metal Value 10,867.20
 *   Premium 0.5 USD @ 3.674 per OZ
 *     → 0.05906088 AED/g                          → Premium Value 118.12
 *   Gross 10,985.32, Rounding (0.32), Discount 0, Add. Charges 0
 *     → Net 10,985.00 = Outstanding = Total (cash 0, other 0)
 *
 * Runs against the development MySQL database (cfg() reads tbl_config):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurchaseFixingMathTest.php
 */
class PurchaseFixingMathTest extends TestCase
{
    private float $gramsPerOunce;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gramsPerOunce = WeightUom::gramsPer('OZ');
    }

    /** The screenshot's metal rate: 46 USD @ 3.674 per OZ → 5.43360072 AED/g → 10,867.20 on 2,000 g. */
    public function test_ounce_metal_rate_converts_to_a_per_gram_rate_and_metal_value(): void
    {
        $expectedPerGram = round(46 * 3.674 / $this->gramsPerOunce, 8);

        $this->assertSame($expectedPerGram, PurchaseFixingMath::perGram(46, 3.674, 'OZ'));
        $this->assertSame($expectedPerGram, PurchaseFixingMath::metalRateAed(46, 3.674, 'OZ'));
        $this->assertSame(10867.20, PurchaseFixingMath::metalValue(2000, $expectedPerGram));
    }

    /** The screenshot's footer: premium adds, rounding −0.32 takes gross 10,985.32 to net 10,985.00. */
    public function test_positive_premium_adds_and_rounding_gives_the_net(): void
    {
        $premiumPerGram = round(0.5 * 3.674 / $this->gramsPerOunce, 8);

        $this->assertSame($premiumPerGram, PurchaseFixingMath::premiumRateAed(0.5, 3.674, 'OZ'));
        $this->assertSame(118.12, PurchaseFixingMath::premiumValue(2000, $premiumPerGram));

        $metalPerGram = PurchaseFixingMath::metalRateAed(46, 3.674, 'OZ');
        $totals = PurchaseFixingMath::totals(2000, $metalPerGram, $premiumPerGram, rounding: -0.32);

        $this->assertSame(10867.20, $totals['metal_value']);
        $this->assertSame(118.12, $totals['premium_value']);
        $this->assertSame(10985.32, $totals['gross_amount']);
        $this->assertSame(10985.00, $totals['net_amount']);
        $this->assertSame(10985.00, $totals['outstanding'], 'cash 0 / other 0');
        $this->assertSame(10985.00, $totals['total'], 'Total Amount equals Net');
    }

    /**
     * Stones (the WinGold Item Details popup): 2,000 g gross with 50 g of stones leaves 1,950 g of
     * metal; the metal and premium are priced on those 1,950 g and the stones apart, 50 g × 10 AED =
     * 500.00. Gross 10,595.52 + 115.17 + 500.00 = 11,210.69, rounding −0.32 → net 11,210.37.
     */
    public function test_stones_come_off_the_gross_weight_and_are_priced_apart(): void
    {
        $this->assertSame(1950.0, PurchaseFixingMath::netWeight(2000, 50));
        $this->assertSame(500.0, PurchaseFixingMath::stoneValue(50, 10));

        $net = PurchaseFixingMath::netWeight(2000, 50);
        $totals = PurchaseFixingMath::totals(
            $net, PurchaseFixingMath::metalRateAed(46, 3.674, 'OZ'), PurchaseFixingMath::premiumRateAed(0.5, 3.674, 'OZ'),
            rounding: -0.32, stoneWeight: 50, stoneRate: 10,
        );

        $this->assertSame(10595.52, $totals['metal_value']);
        $this->assertSame(115.17, $totals['premium_value']);
        $this->assertSame(500.0, $totals['stone_value']);
        $this->assertSame(11210.69, $totals['gross_amount']);
        $this->assertSame(11210.37, $totals['net_amount']);

        // no stones: nothing changes for the screenshot's voucher
        $this->assertSame(0.0, PurchaseFixingMath::totals(2000, 1, 0)['stone_value']);
    }

    /** A negative premium subtracts: gross 10,749.08, rounding −0.08 → net 10,749.00. */
    public function test_negative_premium_subtracts(): void
    {
        $premiumPerGram = PurchaseFixingMath::premiumRateAed(-0.5, 3.674, 'OZ');
        $this->assertSame(round(-0.5 * 3.674 / $this->gramsPerOunce, 8), $premiumPerGram);
        $this->assertSame(-118.12, PurchaseFixingMath::premiumValue(2000, $premiumPerGram));

        $totals = PurchaseFixingMath::totals(
            2000,
            PurchaseFixingMath::metalRateAed(46, 3.674, 'OZ'),
            $premiumPerGram,
            rounding: round(-(10867.20 - 118.12 - floor(10867.20 - 118.12)), 2),
            cashPayment: 10000.0,
            otherPayment: 500.0,
        );

        $this->assertSame(-118.12, $totals['premium_value']);
        $this->assertSame(10749.08, $totals['gross_amount']);
        $this->assertSame(10749.00, $totals['net_amount'], 'gross + rounding −0.08 − discount 0 + charges 0');
        $this->assertSame(249.00, $totals['outstanding'], 'net − cash 10,000 − other 500');
        $this->assertSame(10749.00, $totals['total']);
    }

    /** GMS is already per gram (exchange applied, ÷ 1); KG ÷ 1,000; TTB ÷ 116.64; CT ÷ 0.2. */
    public function test_the_other_weight_uoms_convert(): void
    {
        $this->assertSame(round(500 * 3.674 / 1, 8), PurchaseFixingMath::perGram(500, 3.674, 'GMS'));
        $this->assertSame(round(500000 * 3.674 / 1000, 8), PurchaseFixingMath::perGram(500000, 3.674, 'KG'));
        $this->assertSame(round(1166.4 * 1 / 116.64, 8), PurchaseFixingMath::perGram(1166.4, 1, 'TTB'));
        $this->assertSame(round(2 * 1 / 0.2, 8), PurchaseFixingMath::perGram(2, 1, 'CT'));

        $this->assertSame(0.2, WeightUom::gramsPer('CT'));
        $this->assertSame(1.0, WeightUom::gramsPer('GMS'));
        $this->assertSame(1000.0, WeightUom::gramsPer('KG'));
        $this->assertSame(116.64, WeightUom::gramsPer('TTB'));
    }

    /** PCS is a valid alias but has no gram conversion; an unknown alias is not valid. */
    public function test_pcs_has_no_gram_conversion(): void
    {
        $this->assertTrue(WeightUom::isValid('PCS'));
        $this->assertFalse(WeightUom::convertsToGrams('PCS'));
        $this->assertFalse(WeightUom::isValid('XYZ'));

        $this->expectException(\InvalidArgumentException::class);
        PurchaseFixingMath::perGram(1, 1, 'PCS');
    }

    /** The UOM list in the WinGold order: CT, GMS, KG, OZ, PCS, TTB. */
    public function test_the_uom_options_keep_the_reference_order(): void
    {
        $this->assertSame(['CT', 'GMS', 'KG', 'OZ', 'PCS', 'TTB'], array_keys(WeightUom::options()));
        $this->assertSame('OUNCE', WeightUom::options()['OZ']);
        $this->assertSame('TEN TOLA BAR', WeightUom::options()['TTB']);
    }
}
