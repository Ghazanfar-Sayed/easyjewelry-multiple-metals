<?php

namespace Tests\Feature;

use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\KaratPricing;
use App\Support\HedgeFixing;
use App\Support\MakingVat;
use App\Support\NoGoldValue;
use App\Support\Stones;
use Tests\TestCase;

/**
 * The line maths of stones (App\Support\Stones, user 2026-12-19): a 21K line of 100 g gross with 5 g of
 * stones at 40 per gram. The gold is valued on the 95 g net (pure = 95 × 0.875), the stones (200) are part
 * of the subtotal apart from the metal and the making, and never taxed: a Fix W/O Hedge line pays VAT on
 * subtotal − stones, a hedged line on its making only; a wholesale subtotal = (making + metal + stones in
 * the base currency) ÷ exchange rate. The header total making (MakingVat::total()) adds the stones.
 *
 * Reads tbl_config (VAT rate, grams per ounce) only, writes nothing:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesMathTest.php
 */
class StonesMathTest extends TestCase
{
    private const GROSS = 100.0;

    private const PURITY = 0.875;

    private const STONE_WEIGHT = 5.0;

    private const STONE_RATE = 40.0;

    private const OZ_RATE = 9000.0;

    public function test_the_stone_helpers_work_out_net_weight_value_and_totals(): void
    {
        $this->assertEqualsWithDelta(95.0, Stones::netWeight('100', '5'), 1e-9);
        $this->assertEqualsWithDelta(0.0, Stones::netWeight(3, 5), 1e-9, 'never below zero');
        $this->assertEqualsWithDelta(200.0, Stones::baseValue(5, 40), 1e-9);
        $this->assertEqualsWithDelta(100.0, Stones::value(5, 40, 2), 1e-9, 'in the document currency');

        $line = Stones::line(['stone_weight' => '-1', 'stone_rate' => '40', 'stone_value' => '999'], 1);
        $this->assertSame(0.0, $line['stone_value'], 'a negative weight is no stones, the posted value is never trusted');

        $this->assertSame(['totalstoneweight' => 7.5, 'totalstonevalue' => 300.0], Stones::totals([
            ['stone_weight' => 5, 'stone_value' => 200],
            (object) ['stone_weight' => '2.5', 'stone_value' => '100'],
        ]));

        $header = ['totalmaking' => 1350, 'subtotalmaking' => 1000, 'totalstonevalue' => 300];
        $this->assertEqualsWithDelta(50.0, Stones::makingVat($header), 1e-9);
        $this->assertEqualsWithDelta(9800.0, Stones::taxableSubtotal(['subtotal' => 10000, 'stone_value' => 200]), 1e-9);
    }

    public function test_a_retail_fix_bill_line_takes_the_gold_off_the_net_weight_and_no_vat_on_the_stones(): void
    {
        $rate = BillMath::vatRate();
        $line = BillMath::recomputeLine($this->line(['subtotal' => 30000]), $this->billHeader(), BillMath::RETAIL, true);

        $pure = (self::GROSS - self::STONE_WEIGHT) * self::PURITY;
        $metal = BillMath::metalValue($pure, self::OZ_RATE, 1, true);

        $this->assertEqualsWithDelta($pure, $line['pweight'], 0.001);
        $this->assertEqualsWithDelta(200.0, $line['stone_value'], 0.001);
        $this->assertEqualsWithDelta(30000 - $metal - 200, $line['totalmaking'], 0.011);
        $this->assertEqualsWithDelta((30000 - $metal - 200) / self::GROSS, $line['unitmaking'], 0.011, 'unit making = making ÷ gross weight');
        $this->assertEqualsWithDelta((30000 - 200) * $rate / 100, $line['vat'], 0.011);
        $this->assertEqualsWithDelta(30000 + (30000 - 200) * $rate / 100, $line['total'], 0.011);
    }

    public function test_typing_the_total_of_a_retail_bill_line_solves_the_subtotal_with_untaxed_stones(): void
    {
        $rate = BillMath::vatRate();
        $line = BillMath::recomputeLine($this->line(['total' => 31000]), $this->billHeader(), BillMath::RETAIL, true, 'total');

        $this->assertEqualsWithDelta((31000 + $rate / 100 * 200) / (1 + $rate / 100), $line['subtotal'], 0.011);
        $this->assertEqualsWithDelta(($line['subtotal'] - 200) * $rate / 100, $line['vat'], 0.011);
        $this->assertEqualsWithDelta(31000, $line['subtotal'] + $line['vat'], 0.011);
    }

    public function test_a_hedged_bill_line_is_taxed_on_its_making_only(): void
    {
        $rate = BillMath::vatRate();
        $line = BillMath::recomputeLine($this->line(['subtotal' => 30000]), $this->billHeader(['hedged' => true]), BillMath::RETAIL, true);

        $this->assertEqualsWithDelta($line['totalmaking'] * $rate / 100, $line['vat'], 0.011);
        $metal = BillMath::metalValue((self::GROSS - self::STONE_WEIGHT) * self::PURITY, self::OZ_RATE, 1, true);
        $this->assertEqualsWithDelta(30000 - $metal - 200, $line['totalmaking'], 0.011);
    }

    public function test_a_wholesale_bill_line_adds_the_stones_in_the_base_currency(): void
    {
        $rate = BillMath::vatRate();
        // a USD bill at 2: the stone rate is per gram in the base currency, the value in the document's
        $line = BillMath::recomputeLine($this->line(['totalmaking' => 1000]), $this->billHeader(['exchangerate' => 2]), BillMath::WHOLESALE, false);

        $metal = BillMath::metalValue((self::GROSS - self::STONE_WEIGHT) * self::PURITY, self::OZ_RATE, 2, false);

        $this->assertEqualsWithDelta(100.0, $line['stone_value'], 0.001);
        $this->assertEqualsWithDelta((1000 + $metal + 200) / 2, $line['subtotal'], 0.011);
        $this->assertEqualsWithDelta(($line['subtotal'] - 100) * $rate / 100, $line['vat'], 0.011);
        $this->assertEqualsWithDelta(1000 / self::GROSS, $line['unitmaking'], 0.006, 'unit making = making ÷ gross weight');
    }

    public function test_the_stones_never_lower_the_making(): void
    {
        // the user's case (2026-12-21): 100 g gross with 50 g of stones at a making of 10 / g = 1,000, not 500; the
        // gold stays on the 50 g net
        $line = $this->line(['gweight' => 100, 'stone_weight' => 50, 'stone_rate' => 0, 'purity' => 1, 'unitmaking' => 10]);
        $invoice = InvoiceMath::recomputeLine($line, $this->invoiceHeader(), InvoiceMath::WHOLESALE);

        $this->assertEqualsWithDelta(1000.0, InvoiceMath::num($invoice['totalmaking']), 0.001);
        $this->assertEqualsWithDelta(50.0, InvoiceMath::num($invoice['pweight']), 0.001);
    }

    public function test_bill_totals_carry_the_stone_weight_and_value(): void
    {
        $header = $this->billHeader();
        $lines = [
            BillMath::recomputeLine($this->line(['subtotal' => 30000]), $header, BillMath::RETAIL, true),
            BillMath::recomputeLine($this->line(['subtotal' => 20000, 'stone_weight' => 0, 'stone_rate' => 0]), $header, BillMath::RETAIL, true),
        ];

        $totals = BillMath::totals($lines, 0);

        $this->assertEqualsWithDelta(5.0, $totals['totalstoneweight'], 1e-9);
        $this->assertEqualsWithDelta(200.0, $totals['totalstonevalue'], 1e-9);
        $this->assertEqualsWithDelta(50000.0, $totals['subtotal'], 1e-9);
    }

    public function test_a_retail_invoice_line_values_the_gold_on_the_net_weight_and_leaves_the_stones_untaxed(): void
    {
        $rate = InvoiceMath::vatRate();
        $row = InvoiceMath::recomputeLine($this->line(['subtotal' => 30000]), $this->invoiceHeader(), InvoiceMath::RETAIL);

        $pure = (self::GROSS - self::STONE_WEIGHT) * self::PURITY;
        $metal = InvoiceMath::retailMetalValue($pure, self::OZ_RATE, 1);

        $this->assertEqualsWithDelta($pure, InvoiceMath::num($row['pweight']), 0.001);
        $this->assertEqualsWithDelta(200.0, InvoiceMath::num($row['stone_value']), 0.001);
        $this->assertEqualsWithDelta(30000 - $metal - 200, InvoiceMath::num($row['totalmaking']), 0.011);
        $this->assertEqualsWithDelta((30000 - 200) * $rate / 100, InvoiceMath::num($row['vat']), 0.011);

        $typed = InvoiceMath::recomputeLine($this->line(['total' => 31000]), $this->invoiceHeader(), InvoiceMath::RETAIL, 'total');
        $this->assertEqualsWithDelta(31000, InvoiceMath::num($typed['subtotal']) + InvoiceMath::num($typed['vat']), 0.011);
        $this->assertEqualsWithDelta((InvoiceMath::num($typed['subtotal']) - 200) * $rate / 100, InvoiceMath::num($typed['vat']), 0.011);
    }

    public function test_a_hedged_and_a_wholesale_invoice_line_tax_the_making_only(): void
    {
        $rate = InvoiceMath::vatRate();

        $hedged = InvoiceMath::recomputeLine($this->line(['subtotal' => 30000]), $this->invoiceHeader(['hedged' => true]), InvoiceMath::RETAIL);
        $this->assertEqualsWithDelta(InvoiceMath::num($hedged['totalmaking']) * $rate / 100, InvoiceMath::num($hedged['vat']), 0.011);

        $wholesale = InvoiceMath::recomputeLine($this->line(['unitmaking' => 10]), $this->invoiceHeader(['exchangerate' => 2, 'metalexchangerate' => 3.6725]), InvoiceMath::WHOLESALE);
        $metal = InvoiceMath::wholesaleMetalValue((self::GROSS - self::STONE_WEIGHT) * self::PURITY, self::OZ_RATE, 3.6725);
        $this->assertEqualsWithDelta(100.0, InvoiceMath::num($wholesale['stone_value']), 0.001);
        // making 10 / g on the GROSS grams, stones included
        $making = 10 * self::GROSS;
        $this->assertEqualsWithDelta($making, InvoiceMath::num($wholesale['totalmaking']), 0.011);
        $this->assertEqualsWithDelta(($making + $metal + 200) / 2, InvoiceMath::num($wholesale['subtotal']), 0.011);
        $this->assertEqualsWithDelta($making / 2 * $rate / 100, InvoiceMath::num($wholesale['vat']), 0.011);
    }

    public function test_the_header_total_making_adds_the_untaxed_stones(): void
    {
        $rate = BillMath::vatRate();
        $lines = [['totalmaking' => 1000, 'vat' => 1000 * $rate / 100, 'stone_value' => 200], ['totalmaking' => 500, 'vat' => 0, 'stone_value' => 0]];

        // Unfix: the making + VAT on the making of the taxed lines + the stones
        $this->assertEqualsWithDelta(1500 + 1000 * $rate / 100 + 200, MakingVat::total(HedgeFixing::UNFIX, 1, $lines, 1500, 0), 0.011);
        // Fix W/O Hedge: what the caller worked out + the stones
        $this->assertEqualsWithDelta(1700, MakingVat::total(HedgeFixing::FIX, 1, $lines, 1500, 1500, HedgeFixing::WITHOUT), 0.011);
        // and the VAT read back from such a header leaves the stones out
        $header = ['totalmaking' => MakingVat::total(HedgeFixing::UNFIX, 1, $lines, 1500, 0), 'subtotalmaking' => 1500, 'totalstonevalue' => 200];
        $this->assertEqualsWithDelta(1000 * $rate / 100, Stones::makingVat($header), 0.011);
    }

    /** @return array<string, mixed> a 21K line of 100 g with 5 g of stones at 40 / g, no item (Gold) */
    private function line(array $values): array
    {
        return array_merge([
            'item_id' => 0, 'purity' => self::PURITY, 'quantity' => 1, 'gweight' => self::GROSS,
            'stone_weight' => self::STONE_WEIGHT, 'stone_rate' => self::STONE_RATE, 'taxable' => 1, 'tax_code' => null,
        ], $values);
    }

    /** @return array<string, mixed> a taxed bill at the manual Rate (Ounce), not linked to the karat rates */
    private function billHeader(array $values = []): array
    {
        return array_merge(['billtax' => 1, 'metalozrate' => self::OZ_RATE, 'exchangerate' => 1, KaratPricing::SWITCH => false, 'hedged' => false, 'metalrate' => null, NoGoldValue::FIELD => false], $values);
    }

    /** @return array<string, mixed> the same for an invoice */
    private function invoiceHeader(array $values = []): array
    {
        return array_merge(['invoicetax' => 1, 'metalozrate' => self::OZ_RATE, 'metalexchangerate' => 1, 'exchangerate' => 1, KaratPricing::SWITCH => false, 'hedged' => false, 'metalrate' => null, NoGoldValue::FIELD => false], $values);
    }
}
