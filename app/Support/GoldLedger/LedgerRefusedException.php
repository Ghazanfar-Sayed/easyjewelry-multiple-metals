<?php

namespace App\Support\GoldLedger;

use Brick\Math\BigDecimal;
use RuntimeException;

/**
 * A document the gold ledger refuses to post (only once the ledger is live — see
 * App\Services\GoldLedger\GoldLedger::enforcing()). Thrown inside the writer's transaction, so
 * nothing of the document is saved; both UIs turn it into a message (bootstrap/app.php,
 * App\Filament\Support\ReportsLedgerRefusal).
 */
class LedgerRefusedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $title = 'Not enough priced gold',
        public readonly string $reference = '',
    ) {
        parent::__construct($message);
    }

    /** A priced disposal with fewer priced grams on hand than it takes out. */
    public static function short(string $reference, string $what, BigDecimal $needed, BigDecimal $available, BigDecimal $later, string $date): self
    {
        $message = sprintf(
            '%s needs %s g of priced %s on %s, but only %s g is priced on or before that date.',
            $reference, self::grams($needed), $what, date('d/m/Y', strtotime($date)), self::grams($available)
        );

        if ($later->isPositive()) {
            $message .= sprintf(' %s g more is priced after that date.', self::grams($later));
        }

        $message .= ' Fix (price) the metal first — a Fix purchase or a buy fixing — or save the document as Unfix.';

        return new self($message, 'Not enough priced gold', $reference);
    }

    /** An edit / delete that would take back priced grams another document already took out. */
    public static function takesBack(string $reference, string $consumer, BigDecimal $grams, string $date): self
    {
        return new self(sprintf(
            '%s cannot be changed this way: %s g of the priced metal it brought in was already taken out by %s on %s. Change or delete %s first.',
            $reference, self::grams($grams), $consumer, date('d/m/Y', strtotime($date)), $consumer
        ), 'Priced gold already used', $reference);
    }

    private static function grams(BigDecimal $grams): string
    {
        try {
            $accuracy = (int) cfg('weight_accuracy', 3);
        } catch (\Throwable) {
            $accuracy = 3; // no application (the DB-free unit tests)
        }

        return number_format(Dec::float($grams), max(0, $accuracy));
    }
}
