<?php

namespace Tests\Unit\GoldLedger;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\ObligationNetting;
use PHPUnit\Framework\TestCase;

/**
 * Dec, ItemMetal::derive() and ObligationNetting without a database:
 * vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/GoldLedger
 */
class SupportTest extends TestCase
{
    public function test_a_legacy_double_is_read_exactly(): void
    {
        $this->assertSame('91.600000', (string) Dec::weight(91.6));
        $this->assertSame('0.916700', (string) Dec::purity(0.9167));
        $this->assertSame('0.100000', (string) Dec::amount(0.1 + 0.2 - 0.2));
        $this->assertSame('0.000000', (string) Dec::amount(null));
        $this->assertSame('0.000000', (string) Dec::amount('abc'));
        $this->assertSame('1234.567890', (string) Dec::amount('1234.56789'));
    }

    public function test_a_share_adds_up_to_the_whole(): void
    {
        $third = Dec::share(Dec::amount(100), Dec::weight(1), Dec::weight(3));
        $this->assertSame('33.333333', (string) $third);
        $this->assertTrue(Dec::share(Dec::amount(5), Dec::weight(1), Dec::weight(0))->isZero());
        $this->assertNull(Dec::div(Dec::amount(5), Dec::weight(0)));
    }

    public function test_item_metal_is_derived_from_the_karat_label(): void
    {
        $this->assertSame(ItemMetal::GOLD, ItemMetal::derive('22', 'Chain', 0.916));
        $this->assertSame(ItemMetal::GOLD, ItemMetal::derive('24-999', 'Bar', 0.999));
        $this->assertSame(ItemMetal::GOLD, ItemMetal::derive('750', 'Ring', 0.75));
        $this->assertSame(ItemMetal::SILVER, ItemMetal::derive('925', 'Ring', 0.925));
        $this->assertSame(ItemMetal::SILVER, ItemMetal::derive('', 'Silver bangle', 0.925));
        $this->assertSame(ItemMetal::PLATINUM, ItemMetal::derive('', 'Platinum band', 0.95));
        $this->assertSame(ItemMetal::NON_METAL, ItemMetal::derive('', 'Gift box', 0));
        $this->assertSame(ItemMetal::UNCLASSIFIED, ItemMetal::derive('', 'Misc', 0.5));
    }

    public function test_obligations_are_matched_fifo_and_the_rest_stays_open(): void
    {
        $result = ObligationNetting::match([
            ['id' => 1, 'qty' => Dec::weight(100), 'ob_date' => '2026-01-01'], // unfix sale
            ['id' => 2, 'qty' => Dec::weight(50), 'ob_date' => '2026-01-02'],  // unfix sale
            ['id' => 3, 'qty' => Dec::weight(-120), 'ob_date' => '2026-01-05'], // fixing
            ['id' => 4, 'qty' => Dec::weight(-40), 'ob_date' => '2026-01-06'], // metal received
        ]);

        $this->assertCount(3, $result['matches']);
        $this->assertSame([1, 3], [$result['matches'][0]['open_id'], $result['matches'][0]['settle_id']]);
        $this->assertSame('100.000000', (string) $result['matches'][0]['qty']);
        $this->assertSame('20.000000', (string) $result['matches'][1]['qty']);
        $this->assertSame([2, 4], [$result['matches'][2]['open_id'], $result['matches'][2]['settle_id']]);
        $this->assertSame('30.000000', (string) $result['matches'][2]['qty']);

        // 10 g more was received than was owed: the company now owes the party 10 g
        $this->assertSame(['4'], array_map('strval', array_keys($result['open'])));
        $this->assertSame('-10.000000', (string) $result['open'][4]);
    }
}
