<?php

namespace App\Support\Fifo;

/**
 * What one pure gram of an item is worth on a date, for the FIFO valuations that have no price
 * of their own (FifoEngine): an unpriced inflow arriving when nothing is on hand, and a
 * shortfall no inflow ever covered.
 *
 *  - perGram(): the item's weighted-average purchase cost (sum of the priced purchase values /
 *    their pure grams) up to the date — before its first purchase, over all its purchases; an
 *    item never bought at a price falls back to the gold market rate (MarketRate). A weighted
 *    average, not the latest purchase, because piece items (tops, nose pins) are often entered
 *    with nominal weights such as 0.001 g for 1,200 AED;
 *  - ceiling(): no derived valuation may exceed CEILING x the gold market value of a pure gram
 *    on the date, for the same reason (a 0.001 g layer must not price 49 g of stock). Priced
 *    lines are never capped — they are real money. Silver never comes near a gold ceiling.
 */
final class ReferencePrice
{
    public const CEILING = 2.0;

    /** @var array<int, array{0: list<string>, 1: list<float>, 2: float}> item id => [dates, cumulative averages, overall average] */
    private array $purchases = [];

    /** @var array<string, float> */
    private array $marketCache = [];

    /** @param  iterable<Movement>  $movements */
    public function __construct(iterable $movements, private readonly MarketRate $market)
    {
        $byItem = [];
        foreach ($movements as $m) {
            if ($m->kind === Movement::PURCHASE && $m->value !== null && $m->value > 0 && $m->pweight > 0) {
                $byItem[$m->itemId][] = $m;
            }
        }

        foreach ($byItem as $itemId => $purchases) {
            usort($purchases, fn (Movement $a, Movement $b) => $a->sortKey() <=> $b->sortKey());

            $value = 0.0;
            $grams = 0.0;
            $dates = [];
            $averages = [];
            foreach ($purchases as $m) {
                $value += $m->value;
                $grams += $m->pweight;
                $dates[] = $m->date;
                $averages[] = $value / $grams;
            }

            $this->purchases[$itemId] = [$dates, $averages, $value / $grams];
        }
    }

    public function perGram(Movement $m): float
    {
        if (! isset($this->purchases[$m->itemId])) {
            return $this->marketPerGram($m->date);
        }

        [$dates, $averages, $overall] = $this->purchases[$m->itemId];

        return $dates[0] <= $m->date ? (float) MarketRate::pick($dates, $averages, $m->date) : $overall;
    }

    public function ceiling(Movement $m): float
    {
        return self::CEILING * $this->marketPerGram($m->date);
    }

    private function marketPerGram(string $date): float
    {
        return $this->marketCache[$date] ??= $this->market->perGram($date);
    }
}
