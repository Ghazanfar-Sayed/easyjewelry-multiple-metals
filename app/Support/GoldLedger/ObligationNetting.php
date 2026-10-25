<?php

namespace App\Support\GoldLedger;

use Brick\Math\BigDecimal;

/**
 * FIFO matching of one party's unfix metal movements (+ the party owes the company, − the
 * company owes the party): every movement settles the oldest open movements of the other sign,
 * and whatever it does not settle stays open itself. This is how a fixing or a metal voucher is
 * matched against the Unfix weight it settles — the open remainder is the outstanding obligation.
 *
 * Pure function; no price is involved, so a re-match never changes a P&L figure.
 */
final class ObligationNetting
{
    /**
     * @param  list<array{id: int, qty: BigDecimal, ob_date: string}>  $movements  oldest first
     * @return array{matches: list<array{open_id: int, settle_id: int, qty: BigDecimal, match_date: string}>, open: array<int, BigDecimal>}
     *                                                                                                                                     open = id => signed grams still outstanding
     */
    public static function match(array $movements): array
    {
        $matches = [];
        $open = [];      // queue of [id, remaining (signed)] — all of one sign
        $outstanding = [];

        foreach ($movements as $m) {
            $left = Dec::weight($m['qty']);
            if ($left->isZero()) {
                continue;
            }

            while (! $left->isZero() && $open !== [] && $open[0][1]->getSign() !== $left->getSign()) {
                $take = Dec::min($open[0][1]->abs(), $left->abs());

                $matches[] = ['open_id' => $open[0][0], 'settle_id' => (int) $m['id'], 'qty' => $take, 'match_date' => (string) $m['ob_date']];

                $sign = $open[0][1]->getSign();
                $open[0][1] = $open[0][1]->minus($take->multipliedBy($sign));
                $left = $left->minus($take->multipliedBy($left->getSign()));

                if ($open[0][1]->isZero()) {
                    unset($outstanding[$open[0][0]]);
                    array_shift($open);
                } else {
                    $outstanding[$open[0][0]] = $open[0][1];
                }
            }

            if (! $left->isZero()) {
                $open[] = [(int) $m['id'], $left];
                $outstanding[(int) $m['id']] = $left;
            }
        }

        return ['matches' => $matches, 'open' => $outstanding];
    }
}
