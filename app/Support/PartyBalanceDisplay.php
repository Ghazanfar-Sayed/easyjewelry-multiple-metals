<?php

namespace App\Support;

/**
 * How Party Balances shows a balance — look only, shared by the Classic page and the Filament page
 * (styles and tokens: public/css/ej-party-balances.css). It never changes a figure: every amount cell keeps
 * the legacy cell ("-30.000 <b>g</b>") in a hidden span (.ej-pb-export) that the exports read, and shows
 * the absolute value with a direction chip next to it.
 *
 * Direction follows fetchpartbal() / PartyBalanceService::compute(): a positive balance is a debit —
 * sales, payments made to the party and a debit opening add, purchases and receipts subtract — so the
 * party owes the company (You'll receive); a negative one is owed to the party (You'll pay). A figure that
 * rounds to zero at the report's accuracy is settled (the same test that hides a zero party).
 */
final class PartyBalanceDisplay
{
    public const RECEIVE = 'receive';

    public const PAY = 'pay';

    public const SETTLED = 'settled';

    /** receive / pay / settled of a signed balance, at the accuracy it is printed with. */
    public static function direction(float $value, int $accuracy): string
    {
        $rounded = round($value, $accuracy);

        return match (true) {
            $rounded > 0 => self::RECEIVE,
            $rounded < 0 => self::PAY,
            default => self::SETTLED,
        };
    }

    public static function label(string $direction): string
    {
        return match ($direction) {
            self::RECEIVE => 'You\'ll receive',
            self::PAY => 'You\'ll pay',
            default => 'Settled',
        };
    }

    /** ↓ money / metal coming in, ↑ going out, ✓ settled — always shown with the label, never alone. */
    public static function icon(string $direction): string
    {
        return match ($direction) {
            self::RECEIVE => '↓',
            self::PAY => '↑',
            default => '✓',
        };
    }

    /** The direction chip: icon + label, aria-hidden (the cell's screen-reader text says it in words). */
    public static function chip(string $direction, ?string $label = null): string
    {
        $label ??= self::label($direction);
        $text = $direction === self::SETTLED
            ? e($label).' <span class="ej-pb-chip-ico">'.self::icon($direction).'</span>'
            : '<span class="ej-pb-chip-ico">'.self::icon($direction).'</span> '.e($label);

        return '<span class="ej-pb-chip ej-pb-chip--'.$direction.'" aria-hidden="true">'.$text.'</span>';
    }

    /**
     * What a screen reader says for one amount: "You will receive 1,000.00 AED from DEMO CUSTOMER",
     * "DEMO CUSTOMER owes you 1,000.000 g of Silver" …
     */
    public static function speech(string $direction, string $amount, string $unit, string $party, ?string $metal = null): string
    {
        if ($metal !== null) {
            return match ($direction) {
                self::RECEIVE => "{$party} owes you {$amount} {$unit} of {$metal}",
                self::PAY => "You owe {$party} {$amount} {$unit} of {$metal}",
                default => "No {$metal} balance with {$party}",
            };
        }

        return match ($direction) {
            self::RECEIVE => "You will receive {$amount} {$unit} from {$party}",
            self::PAY => "You will pay {$amount} {$unit} to {$party}",
            default => "Settled with {$party}: {$amount} {$unit}",
        };
    }

    /**
     * One amount cell's content: the legacy cell for the exports (hidden), the absolute value with its
     * unit, the chip when asked for, and the words for a screen reader.
     *
     * @param  string  $raw  the legacy cell HTML, exactly as it was exported before
     */
    public static function amount(float $value, int $accuracy, string $unit, string $raw, string $speech, bool $chip = true): string
    {
        $direction = self::direction($value, $accuracy);

        return '<span class="ej-pb-export" hidden>'.$raw.'</span>'
            .'<span class="ej-pb-amt ej-pb-amt--'.$direction.'">'
            .'<span class="ej-pb-fig" aria-hidden="true"><span class="ej-pb-num">'.number_format(abs($value), $accuracy).'</span>'
            .'<span class="ej-pb-unit">'.e($unit).'</span></span>'
            .($chip ? self::chip($direction) : '')
            .'<span class="ej-pb-sr">'.e($speech).'</span>'
            .'</span>';
    }

    /**
     * The direction a row's actions follow: its money balance, else its first metal that is not settled
     * (in column order), else settled.
     *
     * @param  array<int|string, float>  $metals
     * @return array{direction: string, source: string}
     */
    public static function context(float $currency, array $metals, int $amountAccuracy, int $weightAccuracy): array
    {
        $direction = self::direction($currency, $amountAccuracy);
        if ($direction !== self::SETTLED) {
            return ['direction' => $direction, 'source' => 'currency'];
        }
        foreach ($metals as $grams) {
            $direction = self::direction((float) $grams, $weightAccuracy);
            if ($direction !== self::SETTLED) {
                return ['direction' => $direction, 'source' => 'metal'];
            }
        }

        return ['direction' => self::SETTLED, 'source' => 'currency'];
    }

    /** "Last change" cell when the party has no entry. */
    public const NO_CHANGE = '—';

    /**
     * The "Last change" cell of a party (PartyBalanceService::lastChanges()): the app's report date and
     * time, "28/Nov/2026 10:42 AM" (report_datetime()); the date alone when the latest entry has no
     * time; "—" when the party has no entry.
     *
     * @param  array{at: string, timed: bool}|null  $change
     */
    public static function lastChange(?array $change): string
    {
        if ($change === null || ($change['at'] ?? '') === '') {
            return self::NO_CHANGE;
        }

        return report_datetime($change['at'], $change['timed'] ? $change['at'] : null);
    }

    /** What "Last change" sorts on: 'Y-m-d H:i:s', '' for a party with no entry (first ascending). */
    public static function lastChangeKey(?array $change): string
    {
        return (string) ($change['at'] ?? '');
    }

    /** A short figure for the summary strip (1.28M); the full one goes in its title and aria-label. */
    public static function compact(float $value, int $accuracy): string
    {
        $abs = abs($value);

        return match (true) {
            $abs >= 1e9 => number_format($abs / 1e9, 2).'B',
            $abs >= 1e6 => number_format($abs / 1e6, 2).'M',
            default => number_format($abs, $accuracy),
        };
    }

    /**
     * The summary strip of the open tab, worked out from the rows the report already lists (no query):
     * the money to receive and to pay (in the base currency) with the parties of each, the settled
     * parties, and per metal the grams to receive and to pay — never grams of different metals added.
     * $net / $netMetals are the report's own GRAND TOTAL figures.
     *
     * @param  iterable<array{currency_base: float, metals: array<string, float>}>  $rows
     * @param  array<string, float>  $netMetals  metal label => its grand total
     * @return array<string, mixed>
     */
    public static function summary(iterable $rows, float $net, array $netMetals, int $amountAccuracy, int $weightAccuracy): array
    {
        $summary = [
            'net' => $net,
            'net_direction' => self::direction($net, $amountAccuracy),
            'receive' => 0.0, 'receive_count' => 0,
            'pay' => 0.0, 'pay_count' => 0,
            'settled_count' => 0, 'parties' => 0,
            'metals' => [],
        ];
        foreach ($netMetals as $label => $grams) {
            $summary['metals'][$label] = ['net' => (float) $grams, 'direction' => self::direction((float) $grams, $weightAccuracy), 'receive' => 0.0, 'pay' => 0.0];
        }

        foreach ($rows as $row) {
            $summary['parties']++;
            $money = (float) $row['currency_base'];
            $direction = self::direction($money, $amountAccuracy);
            if ($direction === self::RECEIVE) {
                $summary['receive'] += $money;
                $summary['receive_count']++;
            } elseif ($direction === self::PAY) {
                $summary['pay'] -= $money;
                $summary['pay_count']++;
            }
            $settled = $direction === self::SETTLED;
            foreach ($row['metals'] as $label => $grams) {
                if (! isset($summary['metals'][$label])) {
                    continue;
                }
                $direction = self::direction((float) $grams, $weightAccuracy);
                if ($direction === self::RECEIVE) {
                    $summary['metals'][$label]['receive'] += (float) $grams;
                } elseif ($direction === self::PAY) {
                    $summary['metals'][$label]['pay'] -= (float) $grams;
                }
                $settled = $settled && $direction === self::SETTLED;
            }
            if ($settled) {
                $summary['settled_count']++;
            }
        }

        return $summary;
    }
}
