<?php

namespace App\Support\Fifo;

/**
 * One stock movement of a non-barcoded item (tbl_item.barcodeable = 2), in pure grams, as
 * FifoEngine consumes it. Built by NonBarcodeMovements from the document tables, or by hand
 * in tests.
 *
 * Money is always in the base currency (document amount * header exchangerate).
 */
final class Movement
{
    // stock in
    public const PURCHASE = 'purchase';               // tbl_bill_details

    public const OPENING = 'opening';                 // tbl_opening_details

    public const EXCHANGE_IN = 'exchange_in';         // tbl_exchange_metal_details type 2

    public const RECEIPT = 'receipt';                 // tbl_transaction_metal type 2 (metal received)

    public const SALES_RETURN = 'sales_return';       // tbl_sales_return_details

    // stock out
    public const SALE = 'sale';                       // tbl_invoice_details

    public const EXCHANGE_OUT = 'exchange_out';       // tbl_exchange_metal_details type 1

    public const PAYMENT = 'payment';                 // tbl_transaction_metal type 1 (metal paid)

    public const PURCHASE_RETURN = 'purchase_return'; // tbl_purchase_return_details

    public const IN_KINDS = [self::PURCHASE, self::OPENING, self::EXCHANGE_IN, self::RECEIPT, self::SALES_RETURN];

    /** Same-day tie-break: the order the kinds are replayed in (inflows first). */
    public const KIND_ORDER = [
        self::OPENING, self::PURCHASE, self::RECEIPT, self::EXCHANGE_IN, self::SALES_RETURN,
        self::SALE, self::EXCHANGE_OUT, self::PAYMENT, self::PURCHASE_RETURN,
    ];

    /**
     * @param  float|null  $value  inflows: what the grams cost (null = no value of its own → valued at
     *                             the average cost on hand, or the market rate when nothing is on hand)
     * @param  float  $making  inflows with $value = null: added on top of that valuation
     * @param  float  $revenue  sales: the line amount excl. VAT; sales returns: the amount refunded
     * @param  bool  $revenueIncludesCost  sales / returns of a wholesale document without a metal rate:
     *                                     the metal was not priced, so revenue = $revenue + its FIFO cost
     * @param  float  $stoneWeight  the grams of stones inside $gweight (App\Support\Stones); never part of the FIFO
     */
    public function __construct(
        public readonly int $itemId,
        public readonly string $date,
        public readonly string $kind,
        public readonly float $pweight,
        public readonly float $gweight = 0.0,
        public readonly float $quantity = 0.0,
        public readonly int $branch = 0,
        public readonly ?float $value = null,
        public readonly float $making = 0.0,
        public readonly float $revenue = 0.0,
        public readonly bool $revenueIncludesCost = false,
        public readonly int $documentId = 0,
        public readonly int $lineId = 0,
        public readonly float $stoneWeight = 0.0,
    ) {}

    public function isIn(): bool
    {
        return in_array($this->kind, self::IN_KINDS, true);
    }

    /** Sort key: date, inflows before outflows on the same day, then the document and line ids. */
    public function sortKey(): array
    {
        return [$this->date, (int) array_search($this->kind, self::KIND_ORDER, true), $this->documentId, $this->lineId];
    }
}
