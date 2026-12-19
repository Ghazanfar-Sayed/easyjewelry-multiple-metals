<?php

namespace App\Support;

/**
 * The maths of a Purchase Fixing voucher (tbl_purchase_fixing): pure static formulas, no DB except the
 * grams-per-ounce config inside WeightUom. Rounding matches App\Filament\Support\TransactionMath
 * (PHP round(), half up) — per-gram rates 8 decimals, money 2 decimals (the WinGold screenshot's).
 *
 * Verified against the reference screenshot (silver, 2,000 GMS):
 *   46 USD @ 3.674 per OZ      → 46 × 3.674 ÷ 31.1035 = 5.43360072 AED/g  → metal value 10,867.20
 *   premium 0.5 USD @ 3.674 OZ → 0.05906088 AED/g                          → premium value 118.12
 *   gross 10,985.32, rounding −0.32 → net / outstanding / total 10,985.00
 */
class PurchaseFixingMath
{
    /** Decimals of a stored per-gram rate (decimal(20,8) columns). */
    public const RATE_ACCURACY = 8;

    /** Decimals of a money figure, like TransactionMath::amountAccuracy(). */
    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    /** Money rounding, the same round() mode TransactionMath::roundAmount() uses. */
    public static function roundAmount(float $value): float
    {
        return round($value, self::amountAccuracy());
    }

    /**
     * Per-gram price of $rate (per $uom in a currency at $exchangeRate to the base currency), 8 decimals:
     * rate × exchange rate ÷ grams per UOM. PCS / unknown UOMs have no gram conversion.
     */
    public static function perGram(float $rate, float $exchangeRate, string $uom): float
    {
        $grams = WeightUom::gramsPer($uom);
        if ($grams == 0.0) {
            throw new \InvalidArgumentException('Weight UOM ['.$uom.'] has no gram conversion');
        }

        return round($rate * $exchangeRate / $grams, self::RATE_ACCURACY);
    }

    /** tbl_purchase_fixing.metal_rate_aed: metal rate as AED per gram. */
    public static function metalRateAed(float $metalRate, float $metalRateExch, string $rateUom): float
    {
        return self::perGram($metalRate, $metalRateExch, $rateUom);
    }

    /** tbl_purchase_fixing.premium_rate_aed: premium as AED per gram (signed — negative subtracts). */
    public static function premiumRateAed(float $premiumRate, float $premiumExch, string $premiumUom): float
    {
        return self::perGram($premiumRate, $premiumExch, $premiumUom);
    }

    /** Currency value of $weight grams at $perGram per gram. */
    public static function metalValue(float $weight, float $perGram): float
    {
        return self::roundAmount($weight * $perGram);
    }

    /** Premium value of $weight grams at $perGram per gram; negative $perGram subtracts. */
    public static function premiumValue(float $weight, float $perGram): float
    {
        return self::roundAmount($weight * $perGram);
    }

    /** The metal of a piece with stones: gross weight less the stone weight, 3 decimals like the weights. */
    public static function netWeight(float $grossWeight, float $stoneWeight): float
    {
        return round($grossWeight - $stoneWeight, 3);
    }

    /** Stone value of $stoneWeight grams at $stoneRate (base currency per gram). */
    public static function stoneValue(float $stoneWeight, float $stoneRate): float
    {
        return self::roundAmount($stoneWeight * $stoneRate);
    }

    /**
     * Footer totals of a voucher from its weights, per-gram rates and footer inputs:
     *
     *   stone_value  = stone_weight × stone_rate (the stones of the piece, priced apart from the metal)
     *   gross_amount = metal_value + premium_value + stone_value
     *   net_amount   = gross_amount + rounding − discount + additional_charges
     *   outstanding  = net_amount − cash_payment − other_payment
     *   total        = net_amount (the screenshot's "Total Amount" equals Net)
     *
     * @return array{metal_value: float, premium_value: float, stone_value: float, gross_amount: float, net_amount: float, outstanding: float, total: float}
     */
    public static function totals(
        float $weight,
        float $metalPerGram,
        float $premiumPerGram,
        float $rounding = 0.0,
        float $discount = 0.0,
        float $additionalCharges = 0.0,
        float $cashPayment = 0.0,
        float $otherPayment = 0.0,
        float $stoneWeight = 0.0,
        float $stoneRate = 0.0,
    ): array {
        $metalValue = self::metalValue($weight, $metalPerGram);
        $premiumValue = self::premiumValue($weight, $premiumPerGram);
        $stoneValue = self::stoneValue($stoneWeight, $stoneRate);
        $gross = self::roundAmount($metalValue + $premiumValue + $stoneValue);
        $net = self::roundAmount($gross + $rounding - $discount + $additionalCharges);
        $outstanding = self::roundAmount($net - $cashPayment - $otherPayment);

        return [
            'metal_value' => $metalValue,
            'premium_value' => $premiumValue,
            'stone_value' => $stoneValue,
            'gross_amount' => $gross,
            'net_amount' => $net,
            'outstanding' => $outstanding,
            'total' => $net,
        ];
    }
}
