<?php

namespace App\Support\GoldLedger;

/**
 * Codes stored in the gold ledger tables (tbl_ledger_*). See README "Gold ledger".
 *
 * The ledger keeps two things apart that the legacy documents mix on one line:
 *  - PRICED metal: pure grams whose price was agreed (Fix documents, metal fixings, openings with
 *    a cost). They form one FIFO pool per metal and are what the Gold Trading P&L is made of.
 *  - MAKING: the making charge paid on stock. Barcode pieces carry their own making layer; weight
 *    stock is a FIFO pool per item in gross grams. It is what the Making P&L is made of.
 * Unfix metal is neither: it is an obligation in pure grams with the party (tbl_ledger_obligation).
 */
final class Ledger
{
    // ---- tbl_ledger_pool.kind ----
    /** Priced metal of one metal (gold, silver…), pure grams, company-wide. */
    public const POOL_PRICED = 1;

    /** Making cost of one item, gross grams: one layer per barcode piece, FIFO for weight stock. */
    public const POOL_MAKING = 2;

    /** Lock row of one party + metal while its obligations are re-matched. */
    public const POOL_OBLIGATION = 3;

    /** Reserved for manufacturing (not built yet): work in progress. */
    public const POOL_WIP = 4;

    /** Reserved for manufacturing (not built yet): recoverable scrap. */
    public const POOL_SCRAP = 5;

    /** tbl_ledger_pool.ownership: company-owned (customer-owned / consignment reserved). */
    public const OWNER_COMPANY = 1;

    // ---- tbl_ledger_posting.kind ----
    public const POST = 1;

    public const REVERSE = 2;

    // ---- status of layers / allocations / events / obligations / exceptions ----
    public const ACTIVE = 1;

    public const REVERSED = 2;

    /** Allocation moved onto the reposted layer of an edited document (see repointed_to). */
    public const REPOINTED = 3;

    /** Layer of a reversed posting that still holds another document's consumption (soft mode). */
    public const ORPHANED = 4;

    // ---- tbl_ledger_allocation.kind ----
    public const ALLOC_CONSUME = 1;

    public const ALLOC_REPOINT = 2;

    // ---- tbl_ledger_layer.cost_basis ----
    /** The document's own price (Fix line, fixing amount, making on the line). */
    public const BASIS_DOCUMENT = 1;

    /** An opening's "cost per pure gram". */
    public const BASIS_OPENING_RATE = 2;

    /** Deemed: the gold rate on the books for the date (App\Support\Fifo\MarketRate). */
    public const BASIS_BOOK_RATE = 3;

    /** A sales return re-entering at the FIFO cost its sale took out. */
    public const BASIS_RESTORED = 4;

    /** A sales return that could not be linked to its sale: at the refunded price (no P&L). */
    public const BASIS_RETURN_PRICE = 5;

    /** Making carried from the pieces an exchange took out to the pieces it brought in. */
    public const BASIS_CARRIED = 6;

    /** Metal with no making of its own (metal received on a voucher). */
    public const BASIS_ZERO = 7;

    public const BASIS_LABELS = [
        self::BASIS_DOCUMENT => 'Document price',
        self::BASIS_OPENING_RATE => 'Opening cost rate',
        self::BASIS_BOOK_RATE => 'Book rate (deemed)',
        self::BASIS_RESTORED => 'Restored sale cost',
        self::BASIS_RETURN_PRICE => 'Return price',
        self::BASIS_CARRIED => 'Carried from exchange',
        self::BASIS_ZERO => 'No making',
    ];

    // ---- tbl_ledger_posting.origin ----
    public const ORIGIN_PERPETUAL = 1;

    public const ORIGIN_REBUILD = 2;

    // ---- tbl_ledger_run.kind / status ----
    public const RUN_REBUILD = 1;

    public const RUN_GOLIVE = 2;

    public const RUN_RUNNING = 1;

    public const RUN_DONE = 2;

    public const RUN_FAILED = 3;
}
