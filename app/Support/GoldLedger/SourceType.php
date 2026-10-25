<?php

namespace App\Support\GoldLedger;

/**
 * The legacy documents the gold ledger posts (tbl_ledger_document.source_type), with the
 * same-day order they are replayed in: inflows before outflows, like App\Support\Fifo\Movement.
 */
final class SourceType
{
    public const PARTY_OPENING = 'party_opening';

    public const OPENING = 'opening';

    public const BILL = 'bill';

    public const SALES_RETURN = 'sales_return';

    public const FIXING = 'fixing';

    public const VOUCHER = 'voucher';

    public const EXCHANGE = 'exchange';

    public const INVOICE = 'invoice';

    public const PURCHASE_RETURN = 'purchase_return';

    public const TABLES = [
        self::PARTY_OPENING => 'tbl_party',
        self::OPENING => 'tbl_opening',
        self::BILL => 'tbl_bill',
        self::SALES_RETURN => 'tbl_sales_return',
        self::FIXING => 'tbl_fix_metal',
        self::VOUCHER => 'tbl_transaction_metal_main',
        self::EXCHANGE => 'tbl_exchange_metal',
        self::INVOICE => 'tbl_invoice',
        self::PURCHASE_RETURN => 'tbl_purchase_return',
    ];

    public const LABELS = [
        self::PARTY_OPENING => 'Party opening',
        self::OPENING => 'Opening',
        self::BILL => 'Bill',
        self::SALES_RETURN => 'Sales return',
        self::FIXING => 'Fixing',
        self::VOUCHER => 'Metal voucher',
        self::EXCHANGE => 'Exchange',
        self::INVOICE => 'Invoice',
        self::PURCHASE_RETURN => 'Purchase return',
    ];

    /**
     * Same-day replay rank. A buy fixing / metal receipt is an inflow and goes early, a sell
     * fixing / metal payment an outflow and goes late ($inflow = null: the type decides alone).
     */
    public static function rank(string $type, ?bool $inflow = null): int
    {
        return match ($type) {
            self::PARTY_OPENING => 1,
            self::OPENING => 2,
            self::BILL => 3,
            self::SALES_RETURN => 4,
            self::FIXING => $inflow === false ? 10 : 5,
            self::VOUCHER => $inflow === false ? 11 : 6,
            self::EXCHANGE => 7,
            self::INVOICE => 8,
            self::PURCHASE_RETURN => 9,
            default => 12,
        };
    }

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? $type;
    }

    public static function exists(string $type): bool
    {
        return isset(self::TABLES[$type]);
    }

    /** "Invoice #12" — how a document is named in a refusal or an exception. */
    public static function reference(string $type, int $id): string
    {
        return self::label($type).' #'.$id;
    }
}
