<?php

namespace App\Support;

use App\Filament\Support\BillMath;

/**
 * The price of a document's metal when that metal is not Gold (new, no legacy file), shared by the
 * purchase bill (App\Support\BillMetalRate, tbl_bill.metal_rate) and the sales invoice
 * (App\Support\InvoiceMetalRate, tbl_invoice.metal_rate): the base-currency price of one PURE gram,
 * pre-filled from Metal Types (Metal::rate()) and editable per document. A document of one metal
 * (App\Support\DocumentMetal) other than Gold has no use for an ounce rate: its page shows
 * "<Metal> rate (<base> / pure g)" where Gold shows Rate (Ounce), its lines and totals are priced at it,
 * and its hedge fixing (DocumentFixing::raise()) takes it as the fixing's gram rate.
 *
 * NULL on a Gold document, on an old "Mixed" one and on every document saved before the column: a
 * non-gold document with NULL reads Metal::rate() of its metal (of()).
 *
 * The document's gold fields (metalozrate / metalgrate / metalexchangerate) are still posted, hidden, with
 * what they posted before (today's gold rate on a Fix document, 0 on an Unfix one W/O Hedge), so every
 * reader of those columns — Fix / Unfix detection, the FIFO gold market rate, the stock ledger — keeps
 * reading them as before. Where a non-gold document needs to know whether it prices its metal, it asks
 * its metal rate, never the gold rate.
 *
 * Classic pages post the rate as `metal_rate` (only on a non-gold document: the field is not rendered on
 * a Gold or Mixed one); the Filament forms carry it as the `metal_rate` state. Each subclass names its
 * document (static::DOCUMENT) for the messages; every method is static and reads it by late static binding.
 */
abstract class DocumentMetalRate
{
    /** The posted / form field and the column of tbl_bill / tbl_invoice. */
    public const INPUT = 'metal_rate';

    /** The document word of the messages ("bill", "invoice"). */
    protected const DOCUMENT = 'document';

    /** Whether a document of $metal (a metal_type_id value; null = Mixed) is priced by its own metal rate. */
    public static function applies(mixed $metal): bool
    {
        $metal = DocumentMetal::stored($metal);

        return $metal !== null && $metal !== Metal::GOLD;
    }

    /** The Metal Types rate a new document of $metal starts from (0 = not priced yet); null for Gold / Mixed. */
    public static function default(mixed $metal): ?float
    {
        return static::applies($metal) ? Metal::rate($metal) : null;
    }

    /** The rate of a stored document: its metal_rate, else its metal's Metal Types rate; null for a Gold / Mixed one. */
    public static function of(?object $document): ?float
    {
        if ($document === null || ! static::applies($document->metal_type_id ?? null)) {
            return null;
        }

        $stored = $document->metal_rate ?? null;

        return $stored === null || $stored === '' ? Metal::rate($document->metal_type_id) : (float) $stored;
    }

    /** Whether the posted / form value was given (an old form, or a Gold page, does not post it). */
    public static function given(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /**
     * The rate to save for a document of $metal: null on a Gold / Mixed one; the posted / form value when
     * given, else the metal's Metal Types rate (an old form that posts no rate).
     */
    public static function forSave(mixed $metal, mixed $value): ?float
    {
        if (! static::applies($metal)) {
            return null;
        }

        return static::given($value) ? round(BillMath::n($value), 6) : Metal::rate($metal);
    }

    /**
     * The rate a document's lines are priced at (the maths' header 'metalrate', KaratPricing::metalValue()):
     * the posted / form value of a non-gold document when given; null otherwise — a Gold / Mixed document,
     * or a form that posts no rate, keeps today's pricing (Metal::rate() while Rate (Ounce) is above 0).
     */
    public static function pricing(mixed $metal, mixed $value): ?float
    {
        return static::applies($metal) && static::given($value) ? round(BillMath::n($value), 6) : null;
    }

    /**
     * Why a document cannot be saved with this rate, or null: a Fix document, and a hedged one (its fixing
     * is priced at it), needs a rate above 0. Only checked when the rate was given (a non-gold page posts it).
     */
    public static function error(mixed $metal, mixed $value, mixed $documentType, mixed $hedgeType): ?string
    {
        if (! static::applies($metal) || ! static::given($value)) {
            return null;
        }

        if (! is_numeric(str_replace(',', '', trim((string) $value)))) {
            return '"'.$value.'" is not a number ('.static::label($metal).').';
        }

        $priced = (int) $documentType === HedgeFixing::FIX || HedgeFixing::raises($documentType, $hedgeType);
        if ($priced && ! (BillMath::n($value) > 0)) {
            return 'Enter the '.static::label($metal).' of this '.((int) $documentType === HedgeFixing::FIX ? 'Fix' : 'hedged').' '.static::DOCUMENT.'.';
        }

        return null;
    }

    /**
     * The rate a hedge of this document is checked against (HedgeFixing::error() / problem()): the
     * document's metal rate when it has one, else the gold Rate (Ounce) as before.
     */
    public static function hedgeRate(mixed $metal, mixed $value, mixed $metalozrate): mixed
    {
        return static::applies($metal) && static::given($value) ? $value : $metalozrate;
    }

    /**
     * The metal => rate a hedged document's fixing is priced at (DocumentFixing::raise() $metalRates): the
     * document's metal at its rate; nothing for a Gold / Mixed one.
     *
     * @return array<int, float>
     */
    public static function fixingRates(mixed $metal, ?float $rate): array
    {
        return static::applies($metal) && $rate !== null ? [(int) DocumentMetal::stored($metal) => $rate] : [];
    }

    /** "Silver rate (AED / pure g)". */
    public static function label(mixed $metal): string
    {
        return Metal::label($metal).' rate ('.static::currency().' / pure g)';
    }

    /** The base currency's abbreviation (tbl_currency id 1), AED when it has none. */
    public static function currency(): string
    {
        return (string) (fetchcurrencyabb(1) ?: 'AED');
    }
}
