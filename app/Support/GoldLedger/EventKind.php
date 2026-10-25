<?php

namespace App\Support\GoldLedger;

/**
 * tbl_ledger_event.event_kind — one row per line that realises a result, the fact table of the
 * Gold Trading P&L (GOLD) and the Making P&L (MAKING). The two sets never mix: a gold event has
 * no making and a making event has no gold.
 */
final class EventKind
{
    // ---- gold trading (priced pure grams) ----
    public const FIX_SALE = 10;

    public const SELL_FIXING = 11;

    public const FIX_PURCHASE_RETURN = 12;

    /** Fix sales return: negative revenue and cost, the sale's FIFO cost restored. */
    public const SALES_RETURN = 13;

    /** A priced layer re-priced by an edit after another document had consumed it. */
    public const GOLD_COST_ADJUSTMENT = 14;

    // ---- making ----
    public const MAKING_SALE = 20;

    public const MAKING_SALES_RETURN = 21;

    public const MAKING_PURCHASE_RETURN = 22;

    /** Making of pieces an exchange took out; what was carried to the pieces brought in is not a loss. */
    public const MAKING_EXCHANGE_OUT = 23;

    /** Making of stock paid out on a metal voucher (written off: metal leaves as metal). */
    public const MAKING_VOUCHER_OUT = 24;

    /** A making layer re-priced by an edit after another document had consumed it. */
    public const MAKING_VARIANCE = 25;

    public const GOLD = [self::FIX_SALE, self::SELL_FIXING, self::FIX_PURCHASE_RETURN, self::SALES_RETURN, self::GOLD_COST_ADJUSTMENT];

    public const MAKING = [self::MAKING_SALE, self::MAKING_SALES_RETURN, self::MAKING_PURCHASE_RETURN, self::MAKING_EXCHANGE_OUT, self::MAKING_VOUCHER_OUT, self::MAKING_VARIANCE];

    public const LABELS = [
        self::FIX_SALE => 'Fix sale',
        self::SELL_FIXING => 'Sell fixing',
        self::FIX_PURCHASE_RETURN => 'Fix purchase return',
        self::SALES_RETURN => 'Fix sales return',
        self::GOLD_COST_ADJUSTMENT => 'Cost adjustment',
        self::MAKING_SALE => 'Making on sales',
        self::MAKING_SALES_RETURN => 'Making on sales returns',
        self::MAKING_PURCHASE_RETURN => 'Making on purchase returns',
        self::MAKING_EXCHANGE_OUT => 'Making on exchanges',
        self::MAKING_VOUCHER_OUT => 'Making on metal paid out',
        self::MAKING_VARIANCE => 'Making variance',
    ];

    public static function label(int $kind): string
    {
        return self::LABELS[$kind] ?? 'Event '.$kind;
    }

    public static function isGold(int $kind): bool
    {
        return in_array($kind, self::GOLD, true);
    }
}
