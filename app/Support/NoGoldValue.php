<?php

namespace App\Support;

/**
 * "Don't use gold value" on a wholesale invoice / bill (tbl_invoice.no_gold_value,
 * tbl_bill.no_gold_value; user request 2026-12-10).
 *
 * An Unfix document W/O Hedge is settled in metal: the party owes (or is owed) the pure grams, and
 * in money only the making (fetchpartbals() and the Trial Balance already post just totalmaking for
 * Unfix). With the switch on, the wholesale lines carry no metal value — subtotal = the making — while
 * Rate (Ounce) / Rate (g) are still saved and printed, so the document states the gold price per
 * ounce and per gram for information. The switch only exists on Unfix W/O Hedge: a Fix document is
 * priced in money and a hedged one fixes its metal at the rate, so both keep their gold value.
 * It is on by default whenever Unfix W/O Hedge is chosen and can be switched off.
 *
 * The normal (retail) edit pages can open such a document too. They have no switch, but price its lines
 * without a metal value as well while it stays Unfix W/O Hedge: there making = subtotal - metal value, so
 * the stored rate would turn the making (what the party owes) into a large negative figure.
 */
final class NoGoldValue
{
    /** The form field and the column of tbl_invoice / tbl_bill. */
    public const FIELD = 'no_gold_value';

    /** The switch exists for this type / hedge: Unfix W/O Hedge. */
    public static function applies(mixed $documentType, mixed $hedge): bool
    {
        return (int) $documentType === HedgeFixing::UNFIX && (int) $hedge === HedgeFixing::WITHOUT;
    }

    /** The lines leave the gold value out: the switch is on and the type / hedge allow it. */
    public static function active(mixed $flag, mixed $documentType, mixed $hedge): bool
    {
        return self::applies($documentType, $hedge) && filter_var($flag, FILTER_VALIDATE_BOOLEAN);
    }

    /** The value to store: 1 only when active. */
    public static function forSave(mixed $flag, mixed $documentType, mixed $hedge): int
    {
        return self::active($flag, $documentType, $hedge) ? 1 : 0;
    }

    /** The stored flag of an invoice / bill row: what an edit on the normal (retail) pages starts from, where it has no switch. */
    public static function stored(?object $document): bool
    {
        return (int) ($document->{self::FIELD} ?? 0) === 1;
    }

    /** A saved invoice / bill (its whole row) is without its gold value: the flag is stored and it is still Unfix W/O Hedge. */
    public static function of(?object $document): bool
    {
        return self::active(
            self::stored($document),
            $document->invoicetype ?? $document->billtype ?? null,
            $document->invoicehedgetype ?? $document->billhedgetype ?? null,
        );
    }
}
