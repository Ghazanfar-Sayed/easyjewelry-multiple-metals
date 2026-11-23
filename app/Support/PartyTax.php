<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * A customer's or supplier's tax profile (FTA plan F3), saved by the party forms of both UIs.
 *
 * - country (ISO alpha-2, default AE) and, in the UAE, the emirate: the FTA Audit File lists the
 *   location of each customer and supplier; exports and GCC parties get their own tax codes (F4).
 * - vat_registered + TRN: a UAE party marked VAT registered must have a 15-digit TRN, and any UAE
 *   TRN must be 15 digits. Abroad the field holds the foreign tax number (digits, at most 15).
 * - reverse-charge declaration (Cabinet Decision 127/2024, gold and precious stones between
 *   registered dealers): the date the buyer signed it, an optional expiry and a reference (the
 *   signed copy is uploaded as a party attachment). Only valid for a VAT-registered UAE party.
 * - self-billing agreement: the FTA approval / agreement reference and the period it covers, so a
 *   purchase can be issued as a self-billed tax invoice (F9).
 */
class PartyTax
{
    /** tbl_party columns of the tax profile => default for a new party */
    public const COLUMNS = [
        'country' => Countries::UAE,
        'emirate' => '',
        'vat_registered' => 0,
        'rc_declaration_date' => null,
        'rc_declaration_expiry' => null,
        'rc_declaration_ref' => '',
        'self_billing_ref' => '',
        'self_billing_from' => null,
        'self_billing_to' => null,
    ];

    /**
     * The posted profile as tbl_party columns (trn included), or the first error.
     *
     * @param  array<string, mixed>  $input  keyed by column name; dates as Y-m-d (or blank)
     * @param  bool  $noTrn  the party type has no TRN (Retail): TRN cleared, not VAT registered
     * @return array{0: array<string, mixed>|null, 1: array{field: string, message: string}|null}
     */
    public static function fromInput(array $input, bool $noTrn = false): array
    {
        $country = Countries::normalize($input['country'] ?? '');
        $uae = $country === Countries::UAE;
        $trn = $noTrn ? '' : trim((string) ($input['trn'] ?? ''));
        $registered = ! $noTrn && filter_var($input['vat_registered'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($trn !== '' && ! preg_match($uae ? TaxProfile::TRN_PATTERN : '/^\d{1,15}$/', $trn)) {
            return self::fail('trn', $uae ? 'The TRN must be exactly 15 digits.' : 'The tax number may only contain digits (at most 15).');
        }
        if ($registered && $trn === '') {
            return self::fail('trn', 'A VAT registered party needs its TRN.');
        }

        $values = [
            'trn' => $trn,
            'country' => $country,
            'emirate' => $uae ? Emirates::normalize($input['emirate'] ?? '') : '',
            'vat_registered' => $registered ? 1 : 0,
            'rc_declaration_ref' => mb_substr(trim((string) ($input['rc_declaration_ref'] ?? '')), 0, 100),
            'self_billing_ref' => mb_substr(trim((string) ($input['self_billing_ref'] ?? '')), 0, 100),
        ];

        foreach (['rc_declaration_date', 'rc_declaration_expiry', 'self_billing_from', 'self_billing_to'] as $column) {
            $raw = trim((string) ($input[$column] ?? ''));
            $date = $raw === '' ? null : self::date($raw);
            if ($raw !== '' && $date === null) {
                return self::fail($column, 'Enter a valid date.');
            }
            $values[$column] = $date;
        }

        $hasDeclaration = $values['rc_declaration_date'] !== null || $values['rc_declaration_expiry'] !== null || $values['rc_declaration_ref'] !== '';
        if ($hasDeclaration && (! $registered || ! $uae)) {
            return self::fail('rc_declaration_date', 'A reverse-charge declaration is only for a VAT registered party in the UAE.');
        }
        if ($hasDeclaration && $values['rc_declaration_date'] === null) {
            return self::fail('rc_declaration_date', 'Enter the date the declaration was signed.');
        }
        if ($values['rc_declaration_expiry'] !== null && $values['rc_declaration_expiry'] < $values['rc_declaration_date']) {
            return self::fail('rc_declaration_expiry', 'The declaration cannot expire before it was signed.');
        }

        $hasSelfBilling = $values['self_billing_ref'] !== '' || $values['self_billing_from'] !== null || $values['self_billing_to'] !== null;
        if ($hasSelfBilling && ($values['self_billing_ref'] === '' || $values['self_billing_from'] === null)) {
            return self::fail('self_billing_ref', 'A self-billing agreement needs its reference and start date.');
        }
        if ($values['self_billing_to'] !== null && $values['self_billing_from'] !== null && $values['self_billing_to'] < $values['self_billing_from']) {
            return self::fail('self_billing_to', 'The agreement cannot end before it starts.');
        }

        return [$values, null];
    }

    /**
     * The classic modals' field names (modals/partials/party-tax-fields, suffix "addparty" /
     * "editparty") as fromInput() input.
     *
     * @param  array<string, mixed>  $post
     */
    public static function classicInput(array $post, string $s): array
    {
        // e-invoicing (self-billing): "Has self-billing agreement" = No clears the agreement; a form
        // without the question (older markup) keeps the three fields as sent
        $noAgreement = array_key_exists('selfbilling'.$s, $post) && ! filter_var($post['selfbilling'.$s], FILTER_VALIDATE_BOOLEAN);
        if ($noAgreement) {
            $post['selfbillingref'.$s] = $post['selfbillingfrom'.$s] = $post['selfbillingto'.$s] = '';
        }

        return [
            'trn' => $post['trn'.$s] ?? '',
            'country' => $post['country'.$s] ?? '',
            'emirate' => $post['emirate'.$s] ?? '',
            'vat_registered' => $post['vatregistered'.$s] ?? '0',
            'rc_declaration_date' => $post['rcdeclarationdate'.$s] ?? '',
            'rc_declaration_expiry' => $post['rcdeclarationexpiry'.$s] ?? '',
            'rc_declaration_ref' => $post['rcdeclarationref'.$s] ?? '',
            'self_billing_ref' => $post['selfbillingref'.$s] ?? '',
            'self_billing_from' => $post['selfbillingfrom'.$s] ?? '',
            'self_billing_to' => $post['selfbillingto'.$s] ?? '',
        ];
    }

    /** The party is VAT registered in the UAE with a valid TRN. */
    public static function isUaeRegistered(object|array $party): bool
    {
        $party = (object) $party;

        return (int) ($party->vat_registered ?? 0) === 1
            && Countries::isUae($party->country ?? null)
            && preg_match(TaxProfile::TRN_PATTERN, (string) ($party->trn ?? '')) === 1;
    }

    /** A reverse-charge declaration covers a supply on $date (Y-m-d). */
    public static function hasRcDeclaration(object|array $party, string $date): bool
    {
        $party = (object) $party;
        $from = $party->rc_declaration_date ?? null;
        $to = $party->rc_declaration_expiry ?? null;

        return self::isUaeRegistered($party) && $from !== null && $from <= $date && ($to === null || $date <= $to);
    }

    /** A self-billing agreement covers $date (Y-m-d). */
    public static function hasSelfBilling(object|array $party, string $date): bool
    {
        $party = (object) $party;
        $from = $party->self_billing_from ?? null;
        $to = $party->self_billing_to ?? null;

        return trim((string) ($party->self_billing_ref ?? '')) !== '' && $from !== null && $from <= $date && ($to === null || $date <= $to);
    }

    /** Y-m-d, or the legacy d/m/Y; null when it is not a date. */
    protected static function date(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
                if ($date !== null && $date->format($format) === $value) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable) {
                // next format
            }
        }

        return null;
    }

    /** @return array{0: null, 1: array{field: string, message: string}} */
    protected static function fail(string $field, string $message): array
    {
        return [null, ['field' => $field, 'message' => $message]];
    }
}
