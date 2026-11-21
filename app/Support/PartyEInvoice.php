<?php

namespace App\Support;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;

/**
 * A party's e-invoice buyer data (W0 data readiness, PINT-AE terms), saved by the party forms of both UIs next
 * to its tax profile (App\Support\PartyTax).
 *
 * The buyer of a PINT-AE e-invoice needs: name, postal address (IBT-050 street, IBT-052 city, IBT-055
 * country, IBT-054 subdivision = emirate code, IBR-128-AE), the TRN (IBT-048), the Peppol ID "0235:" + the
 * 10-digit TIN, and a legal registration (IBT-047 + type BTAE-16, authority BTAE-11 for a trade licence,
 * issuing country BTAE-19 for a passport; IBR-149/101/010-AE) — see EInvoiceCodes. Wafeq's `customer`
 * object carries the same data. Columns:
 *
 *  - street  = tbl_party.address (the KYC address, reused; at most 256 characters are sent)
 *  - city    = tbl_party.city (new)
 *  - emirate = tbl_party.emirate, country = tbl_party.country (PartyTax)
 *  - legal_reg_type / legal_reg_id / legal_reg_authority / legal_reg_country (new)
 *
 * A BUSINESS party is one with a TRN: its sales are sent as e-invoices (phase 1 is B2B). It is "e-invoice ready"
 * when missing() is empty. The Peppol ID is derived, never stored.
 */
class PartyEInvoice
{
    /** tbl_party columns of the buyer data => default for a new party */
    public const COLUMNS = [
        'city' => '',
        'legal_reg_type' => '',
        'legal_reg_id' => '',
        'legal_reg_authority' => '',
        'legal_reg_country' => '',
    ];

    /** Field limits (the Wafeq API: Buyer.address.street ≤ 256, city ≤ 128, legal_registration.id ≤ 128). */
    public const STREET_MAX = 256;

    public const CITY_MAX = 128;

    public const LEGAL_ID_MAX = 128;

    /** The "Business parties missing e-invoice data" filter of both party lists. */
    public const FILTER_LABEL = 'Business parties missing e-invoice data';

    /**
     * The posted buyer data as tbl_party columns, or the first error. A column the form did not send keeps
     * $current's value (or the default on add).
     *
     * @param  array<string, mixed>  $input  keyed by column name
     * @return array{0: array<string, string>|null, 1: array{field: string, message: string}|null}
     */
    public static function fromInput(array $input, ?object $current = null): array
    {
        $value = function (string $column) use ($input, $current): string {
            if (array_key_exists($column, $input)) {
                return trim((string) $input[$column]);
            }

            return trim((string) ($current->{$column} ?? self::COLUMNS[$column]));
        };

        $city = $value('city');
        if (mb_strlen($city) > self::CITY_MAX) {
            return self::fail('city', 'The city may be at most '.self::CITY_MAX.' characters.');
        }

        $type = strtoupper($value('legal_reg_type'));
        if ($type !== '' && ! isset(EInvoiceCodes::LEGAL_REGISTRATION_TYPES[$type])) {
            return self::fail('legal_reg_type', 'Choose the legal registration type from the list.');
        }
        $id = $value('legal_reg_id');
        if (mb_strlen($id) > self::LEGAL_ID_MAX) {
            return self::fail('legal_reg_id', 'The registration number may be at most '.self::LEGAL_ID_MAX.' characters.');
        }
        if ($id !== '' && $type === '') {
            return self::fail('legal_reg_type', 'Choose the type of the legal registration (trade licence, Emirates ID, passport …).');
        }

        $authority = $type === EInvoiceCodes::LEGAL_REGISTRATION_WITH_AUTHORITY ? mb_substr($value('legal_reg_authority'), 0, 128) : '';
        $country = '';
        if ($type === EInvoiceCodes::LEGAL_REGISTRATION_WITH_COUNTRY) {
            $country = strtoupper($value('legal_reg_country'));
            if ($country !== '' && ! Countries::valid($country)) {
                return self::fail('legal_reg_country', 'Choose the country that issued the passport.');
            }
        }

        return [[
            'city' => $city,
            'legal_reg_type' => $type,
            'legal_reg_id' => $id,
            'legal_reg_authority' => $authority,
            'legal_reg_country' => $country,
        ], null];
    }

    /**
     * The classic modals' field names (modals/partials/party-tax-fields, suffix "addparty" / "editparty")
     * as fromInput() input — only the fields the form sent.
     *
     * @param  array<string, mixed>  $post
     */
    public static function classicInput(array $post, string $s): array
    {
        $map = [
            'city' => 'city', 'legal_reg_type' => 'legalregtype', 'legal_reg_id' => 'legalregid',
            'legal_reg_authority' => 'legalregauthority', 'legal_reg_country' => 'legalregcountry',
        ];
        $out = [];
        foreach ($map as $column => $name) {
            if (array_key_exists($name.$s, $post)) {
                $out[$column] = $post[$name.$s];
            }
        }

        return $out;
    }

    // ---- derived --------------------------------------------------------------------------------

    /** A business party: it has a TRN, so its sales are B2B e-invoices. */
    public static function isBusiness(object|array $party): bool
    {
        return trim((string) (((object) $party)->trn ?? '')) !== '';
    }

    /**
     * The Peppol participant ID: "0235:" + the first 10 digits of the 15-digit TRN (the TIN), or null
     * without a valid TRN. WG key-terms: the TIN is the first 10 digits of the Corporate Tax TRN, which the
     * VAT TRN usually starts with (VAT group members are the exception).
     */
    public static function peppolId(?string $trn): ?string
    {
        $trn = trim((string) $trn);

        return preg_match(TaxProfile::TRN_PATTERN, $trn) ? EInvoiceCodes::PEPPOL_SCHEME.':'.substr($trn, 0, 10) : null;
    }

    /** A warning about a stored TRN that cannot go on an e-invoice (it is not refused on save), or null. */
    public static function trnWarning(?string $trn): ?string
    {
        $trn = trim((string) $trn);
        if ($trn === '') {
            return null;
        }
        if (! preg_match(TaxProfile::TRN_PATTERN, $trn)) {
            return 'The TRN must be exactly 15 digits for e-invoicing.';
        }

        return null;
    }

    /**
     * What a business party lacks for the e-invoice buyer (PINT-AE) (labels; empty = ready). A party without a TRN
     * is not a business party: [] (walk-in sales are not sent unless the B2C switch is on).
     *
     * @return list<string>
     */
    public static function missing(object|array $party): array
    {
        $party = (object) $party;
        if (! self::isBusiness($party)) {
            return [];
        }

        return self::gaps($party);
    }

    /**
     * The data PINT-AE requires of a party whichever side of the document it is on (labels, empty =
     * complete): the buyer of a sale (missing()) or the SELLER of a self-billed invoice / credit note
     * (missingAsSupplier()).
     *
     * @return list<string>
     */
    protected static function gaps(object $party): array
    {
        $missing = [];
        $trn = trim((string) ($party->trn ?? ''));
        if ($trn === '' || self::trnWarning($trn) !== null) {
            $missing[] = 'a 15-digit TRN';
        }
        $street = trim((string) ($party->address ?? ''));
        if ($street === '') {
            $missing[] = 'the address (street)';
        } elseif (mb_strlen($street) > self::STREET_MAX) {
            $missing[] = 'an address of at most '.self::STREET_MAX.' characters';
        }
        if (trim((string) ($party->city ?? '')) === '') {
            $missing[] = 'the city';
        }
        if (Countries::isUae($party->country ?? Countries::UAE) && ! Emirates::valid($party->emirate ?? null)) {
            $missing[] = 'the emirate';
        }
        $type = (string) ($party->legal_reg_type ?? '');
        if ($type === '' || trim((string) ($party->legal_reg_id ?? '')) === '') {
            $missing[] = 'the legal registration (type and number)';
        } elseif ($type === EInvoiceCodes::LEGAL_REGISTRATION_WITH_COUNTRY && trim((string) ($party->legal_reg_country ?? '')) === '') {
            $missing[] = 'the country that issued the passport'; // IBR-010-AE
        } elseif ($type === EInvoiceCodes::LEGAL_REGISTRATION_WITH_AUTHORITY && trim((string) ($party->legal_reg_authority ?? '')) === '') {
            $missing[] = 'the authority that issued the trade licence'; // IBR-101-AE
        }

        return $missing;
    }

    public static function ready(object|array $party): bool
    {
        return self::isBusiness($party) && self::missing($party) === [];
    }

    // ---- the supplier of a self-billed invoice / credit note ------------------------------------

    /**
     * What a SUPPLIER lacks to be the seller of a self-billed invoice (389) / credit note (261) that we issue
     * for it under a self-billing agreement (labels; empty = ready). Under self-billing the supplier is the
     * seller (IBG-04) and the document follows the PINT-AE self-billing specification
     * (urn:peppol:pint:selfbilling-1@ae-1, ALIGNED-IBRP-001-AE / -002-AE), so it needs what any seller needs
     * (https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/rule/PINT-jurisdiction-aligned-rules/):
     *  - the TRN (IBT-031, IBR-132-AE, IBR-134-AE), which also gives its Peppol ID 0235:<TIN> (IBT-034, IBR-150-AE);
     *  - the postal address: street, city and, in the UAE, the emirate (IBG-05, IBR-143-AE, IBR-128-AE);
     *  - the legal registration with its type (IBT-030 / BTAE-15, IBR-181-AE) and, for a trade licence, the
     *    issuing authority (BTAE-12, IBR-172-AE).
     * These are the buyer checks of missing() without its "has a TRN" gate (a supplier without one lacks it),
     * plus the "VAT registered" tick the self-billed tax invoice print already requires (App\Support\TaxInvoice).
     *
     * @return list<string>
     */
    public static function missingAsSupplier(object|array $party): array
    {
        $party = (object) $party;
        $missing = self::gaps($party);
        if ((int) ($party->vat_registered ?? 0) !== 1) {
            $missing[] = 'the "VAT registered" tick';
        }

        return $missing;
    }

    /** The party has a self-billing agreement (its reference; App\Support\PartyTax::hasSelfBilling() checks the period). */
    public static function hasAgreement(object|array $party): bool
    {
        return trim((string) (((object) $party)->self_billing_ref ?? '')) !== '';
    }

    /**
     * The party form's self-billing badge: [label, colour (Filament), Bootstrap class, tooltip], or null for
     * a party without an agreement.
     *
     * @return array{label: string, color: string, class: string, tooltip: string}|null
     */
    public static function selfBillingBadge(object|array $party): ?array
    {
        if (! self::hasAgreement($party)) {
            return null;
        }
        $missing = self::missingAsSupplier($party);

        return $missing === []
            ? ['label' => 'Self-billing ready', 'color' => 'success', 'class' => 'badge-success', 'tooltip' => 'Peppol ID '.self::peppolId(((object) $party)->trn ?? '')]
            : ['label' => 'Self-billing data missing', 'color' => 'warning', 'class' => 'badge-warning', 'tooltip' => 'Missing: '.implode(', ', $missing)];
    }

    /**
     * The party's e-invoice badge: [label, colour (Filament), Bootstrap class, tooltip], or null for a
     * party without a TRN (walk-in / retail).
     *
     * @return array{label: string, color: string, class: string, tooltip: string}|null
     */
    public static function badge(object|array $party): ?array
    {
        if (! self::isBusiness($party)) {
            return null;
        }
        $missing = self::missing($party);

        return $missing === []
            ? ['label' => 'E-invoice ready', 'color' => 'success', 'class' => 'badge-success', 'tooltip' => 'Peppol ID '.self::peppolId(((object) $party)->trn ?? '')]
            : ['label' => 'E-invoice data missing', 'color' => 'warning', 'class' => 'badge-warning', 'tooltip' => 'Missing: '.implode(', ', $missing)];
    }

    /** "Business parties missing e-invoice data": has a TRN and lacks a buyer field (same rules as missing()). */
    public static function whereMissing(QueryBuilder|EloquentBuilder $query, string $alias = ''): QueryBuilder|EloquentBuilder
    {
        $c = fn (string $column) => ($alias !== '' ? $alias.'.' : '').$column;

        return $query->where($c('trn'), '<>', '')->whereNotNull($c('trn'))
            ->where(fn ($q) => $q
                ->whereRaw($c('trn')." NOT REGEXP '^[0-9]{15}$'")
                ->orWhereRaw('trim(coalesce('.$c('address').", '')) = ''")
                ->orWhereRaw('char_length(trim('.$c('address').')) > '.self::STREET_MAX)
                ->orWhereRaw('trim(coalesce('.$c('city').", '')) = ''")
                ->orWhere(fn ($uae) => $uae->where($c('country'), Countries::UAE)->whereNotIn($c('emirate'), array_keys(Emirates::LIST)))
                ->orWhere($c('legal_reg_type'), '')
                ->orWhereRaw('trim('.$c('legal_reg_id').") = ''")
                ->orWhere(fn ($pas) => $pas->where($c('legal_reg_type'), EInvoiceCodes::LEGAL_REGISTRATION_WITH_COUNTRY)->where($c('legal_reg_country'), ''))
                ->orWhere(fn ($tl) => $tl->where($c('legal_reg_type'), EInvoiceCodes::LEGAL_REGISTRATION_WITH_AUTHORITY)->whereRaw('trim('.$c('legal_reg_authority').") = ''")));
    }

    /** @return array{0: null, 1: array{field: string, message: string}} */
    protected static function fail(string $field, string $message): array
    {
        return [null, ['field' => $field, 'message' => $message]];
    }
}
