<?php

namespace App\Support\GoldLedger;

/** tbl_ledger_exception.kind — what the rebuild and the perpetual posting report for review. */
final class ExceptionKind
{
    /** A priced disposal posted with fewer priced grams than it took out (rebuild / soft mode). */
    public const UNCOVERED_GOLD = 'uncovered_gold';

    /** A making consumption with no making layer left: costed at the item's last making cost. */
    public const UNCOVERED_MAKING = 'uncovered_making';

    /** A sales return whose grams could not be traced to its sale: re-entered at the refund. */
    public const UNLINKED_RETURN = 'unlinked_return';

    /** A hedged document whose hedge fixing does not cover exactly its own pure weight. */
    public const HEDGE_MISMATCH = 'hedge_mismatch';

    /** A reversed layer still holding another document's consumption (soft mode). */
    public const ORPHANED = 'orphaned';

    /** A line of an item whose metal is not set: left out of the priced pools. */
    public const UNCLASSIFIED_METAL = 'unclassified_metal';

    /** The ledger could not post a document (a bug or bad data): the document itself was saved. */
    public const SYNC_FAILED = 'sync_failed';

    public const LABELS = [
        self::UNCOVERED_GOLD => 'Priced gold not covered',
        self::UNCOVERED_MAKING => 'Making cost not covered',
        self::UNLINKED_RETURN => 'Return not linked to its sale',
        self::HEDGE_MISMATCH => 'Hedge does not match',
        self::ORPHANED => 'Consumption left on a reversed layer',
        self::UNCLASSIFIED_METAL => 'Item metal not set',
        self::SYNC_FAILED => 'Ledger posting failed',
    ];

    public static function label(string $kind): string
    {
        return self::LABELS[$kind] ?? $kind;
    }
}
