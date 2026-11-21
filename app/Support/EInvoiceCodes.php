<?php

namespace App\Support;

/**
 * The code lists of UAE e-invoicing (W0 data readiness), in the official PINT-AE / Peppol terms — what we
 * STORE. They are provider-neutral: an ASP adapter (W1: Wafeq first) translates them to its own API where
 * its enum differs (noted on each constant). Only codes are stored and sent, never the labels.
 *
 * Sources:
 *   PINT-AE  = https://docs.peppol.eu/poac/ae/pint-ae/ (PINT AE Billing 1.0.4, code lists + rules)
 *   WG / WR  = https://wafeq-e-invoicing-asp.readme.io/docs/ and /reference/ (the first provider)
 */
final class EInvoiceCodes
{
    /**
     * Country subdivision (IBT-039/054/068/079) of a UAE address: the emirate code. PINT-AE IBR-128-AE:
     * "must be one of (AUH, DXB, SHJ, UAQ, FUJ, AJM, RAK)". Same codes as App\Support\Emirates::LIST; Wafeq
     * takes them unchanged as `address.country_subentity`.
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/rule/PINT-jurisdiction-aligned-rules/
     */
    public const EMIRATES = ['AUH', 'DXB', 'SHJ', 'UAQ', 'FUJ', 'AJM', 'RAK'];

    /**
     * Legal registration identifier type (BTAE-15 seller / BTAE-16 buyer): Commercial/Trade license,
     * Emirates ID, Passport, Cabinet decision (PINT-AE IBR-010/101/183-AE). IBR-183-AE: a buyer's type
     * "should" be the trade licence or the Emirates ID. IBR-101-AE: a trade licence needs the authority name
     * (BTAE-11); IBR-010-AE: a passport needs the issuing country (BTAE-19, ISO 3166-1).
     * Wafeq: `legal_registration.type` TL / EID / PAS / CD (same codes) plus a Wafeq-only "CL" for buyers,
     * which we do not offer.
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/rule/PINT-jurisdiction-aligned-rules/
     * @see https://wafeq-e-invoicing-asp.readme.io/reference/send_invoice_api_v1_invoices_post (Buyer.legal_registration)
     */
    public const LEGAL_REGISTRATION_TYPES = [
        'TL' => 'Commercial / trade licence',
        'EID' => 'Emirates ID',
        'PAS' => 'Passport',
        'CD' => 'Cabinet decision',
    ];

    /** The type that needs the issuing authority name (IBR-101-AE). */
    public const LEGAL_REGISTRATION_WITH_AUTHORITY = 'TL';

    /** The type that needs the issuing country (IBR-010-AE). */
    public const LEGAL_REGISTRATION_WITH_COUNTRY = 'PAS';

    /**
     * Payment means type code (IBT-081), "UNCL4461 — Payment means codes used in AE" (the AE subset; e.g.
     * 48 "bank card" is NOT in it). IBR-191-AE: required on invoices (not credit notes); IBR-192-AE: credit
     * transfer (30) needs the payment account identifier (IBT-084, the IBAN). Wafeq: `payment_means.code`
     * (same codes, default 30) + `payment_means.iban`.
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/codelist/UNCL4461/
     */
    public const PAYMENT_MEANS = [
        '1' => '1 — Instrument not defined',
        '10' => '10 — In cash',
        '20' => '20 — Cheque',
        '21' => '21 — Banker\'s draft',
        '30' => '30 — Credit transfer (needs the IBAN)',
        '49' => '49 — Direct debit',
        '54' => '54 — Credit card',
        '55' => '55 — Debit card',
        '68' => '68 — Online payment service',
    ];

    /** The payment means codes that need the shop's IBAN (IBR-192-AE). */
    public const PAYMENT_MEANS_NEEDING_IBAN = ['30'];

    public const DEFAULT_PAYMENT_MEANS = '30';

    /**
     * Credit note reason code (BTAE-03), "AE-CreditReason — Reasons for credit note" (IBR-001-AE; required on
     * every credit note, IBR-158-AE; a preceding invoice reference is required except with VD, IBR-055-AE).
     * The labels shorten the code list's descriptions. Wafeq: `credit_note_reason_code`, same codes.
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-creditnote/codelist/CreditReason/
     * @see https://wafeq-e-invoicing-asp.readme.io/reference/send_credit_note_api_v1_credit_notes_post
     */
    public const CREDIT_NOTE_REASONS = [
        'DL8.61.1.A' => 'A — The supply was cancelled',
        'DL8.61.1.B' => 'B — The tax treatment changed (the nature of the supply changed)',
        'DL8.61.1.C' => 'C — The agreed price was altered (e.g. bad debt relief)',
        'DL8.61.1.D' => 'D — Goods returned and the price refunded (in full or in part)',
        'DL8.61.1.E' => 'E — The tax was charged or applied in error',
        'VD' => 'VD — Volume discount (no single invoice)',
    ];

    /** The reason code that credits no single invoice (IBR-055-AE: no preceding invoice reference). */
    public const VOLUME_DISCOUNT = 'VD';

    /**
     * The return forms' free-text reason (App\Support\ReturnNote::SALES_REASONS and, W0b, PURCHASE_REASONS:
     * a purchase return sends goods back to the supplier) => the suggested code. "Other" suggests none.
     */
    public const REASON_SUGGESTIONS = [
        'Goods returned by customer' => 'DL8.61.1.D',
        'Defective or damaged item' => 'DL8.61.1.D',
        'Wrong item supplied' => 'DL8.61.1.D',
        'Price or weight correction' => 'DL8.61.1.C',
        'Sale cancelled' => 'DL8.61.1.A',
        'Wrong item received' => 'DL8.61.1.D',
        'Excess quantity received' => 'DL8.61.1.D',
        'Purity or quality not as agreed' => 'DL8.61.1.D',
    ];

    /**
     * Unit of measure (IBT-130), "UNECERec20 — Recommendation 20, including Recommendation 21 codes". The
     * jewellery units the settings map gram / piece / carat to. Wafeq: `unit_code` (default H87).
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/codelist/UNECERec20/
     */
    public const UNIT_CODES = [
        'GRM' => 'GRM — gram',
        'KGM' => 'KGM — kilogram',
        'APZ' => 'APZ — troy ounce',
        'H87' => 'H87 — piece',
        'C62' => 'C62 — one (unit)',
        'CTM' => 'CTM — metric carat',
    ];

    /**
     * Our line tax code (App\Support\TaxCodeStamper) => VAT category code (IBT-151, "AETaxCat — AE VAT
     * category codes"). IG (intra-GCC) has no AE category. Wafeq: `tax_category`, same letters.
     *
     * @see https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/codelist/Aligned-TaxCategoryCodes/
     */
    public const TAX_CATEGORIES = [
        'SR' => 'S',
        'ZR' => 'Z',
        'EX' => 'E',
        'OS' => 'O',
        'RC' => 'AE',
    ];

    /**
     * The Peppol participant scheme of a UAE TIN (ISO 6523 ICD 0235): "0235:" + the 10-digit TIN, i.e. the
     * first 10 digits of the TRN (WG key-terms; IBR-149-AE).
     */
    public const PEPPOL_SCHEME = '0235';

    /** "DL8.61.1.D" => "D — Goods returned …" ('' for an unknown code). */
    public static function reasonLabel(?string $code): string
    {
        return self::CREDIT_NOTE_REASONS[(string) $code] ?? '';
    }

    /** The suggested reason code of a free-text sales / purchase return reason, or null ("Other", unknown). */
    public static function suggestedReason(?string $reason): ?string
    {
        return self::REASON_SUGGESTIONS[(string) $reason] ?? null;
    }
}
