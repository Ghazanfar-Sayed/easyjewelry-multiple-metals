<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A party's contact number with its country dialling code (App\Support\Countries::DIAL_CODES).
 *
 * Stored in tbl_party.contact_number as one string in E.164 form, "+971501234567": the form the
 * legacy Classic modals already saved (intl-tel-input getNumber()), so the names shown everywhere
 * as "party_name contact_number", the searches (LIKE '%…%') and the prints read it unchanged, and
 * it fits the varchar(20) column of the unique key (contact_number, currency, branch).
 *
 * Numbers saved before without a code ("0501234567", the shareholder placeholders "0000000000")
 * stay as they are: the edit forms offer "No code" for them, and the duplicate check treats a
 * number with and without the code as the same one.
 */
class PhoneNumber
{
    /** The default country of a new party's number */
    public const DEFAULT_COUNTRY = Countries::UAE;

    /** The "no code" choice of the picker: a number saved before the codes, kept as it is */
    public const NO_CODE = '';

    /** E.164: at most 15 digits with the country code */
    public const MAX_DIGITS = 15;

    /** The digits after the code, unless LOCAL_LENGTH has the country's own */
    public const MIN_LOCAL = 6;

    /** dialling code => [min, max] digits after the code (UAE: 9 for a mobile, 8 for a landline) */
    public const LOCAL_LENGTH = ['971' => [8, 9]];

    /**
     * The stored value split for the form: [country code or NO_CODE, the digits after the code].
     * A number of a code that several countries share shows with Countries::DIAL_HOME.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(?string $stored): array
    {
        $stored = trim((string) $stored);
        $digits = preg_replace('/\D/', '', $stored);

        if (str_starts_with($stored, '+') || str_starts_with($stored, '00')) {
            $international = str_starts_with($stored, '+') ? $digits : substr($digits, 2);
            if ($dial = self::dialPrefix($international)) {
                return [Countries::dialHome($dial), substr($international, strlen($dial))];
            }
        }

        return [self::NO_CODE, $stored];
    }

    /** The stored value of a country and the digits after its code: "+971501234567". */
    public static function join(string $country, string $local): string
    {
        return '+'.Countries::dialCode($country).$local;
    }

    /**
     * A posted number as the stored value: [value, error message or null].
     *
     * $country is the picker's country (null when the form posted no picker: the number is then
     * taken as a whole, "+971…", "00971…" or one without a code). $local may also be typed with its
     * code ("+971 50 …", "00971…"), which then wins over the picker. Spaces, dashes, dots and brackets
     * are dropped, and the trunk 0 of a local number ("050…" → "50…"), except for Italy and San
     * Marino where it belongs to the number. NO_CODE keeps a number without a code, which only a
     * party saved that way may do. $current is the party's stored number, null for a new party.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function fromInput(?string $country, mixed $local, ?string $current = null): array
    {
        $typed = trim((string) $local);
        if ($typed === '') {
            return ['', 'Enter the contact number.'];
        }

        if (preg_match('/^(\+|00)/', $typed)) {
            [$country, $typed] = self::split($typed);
            if ($country === self::NO_CODE) {
                return ['', 'The dialling code of the contact number is not known.'];
            }
        } elseif ($country === null) {
            // no picker posted: a new party's number is of the UAE, an edited one keeps its code
            $country = $current === null ? self::DEFAULT_COUNTRY : self::split($current)[0];
        }

        $digits = preg_replace('/[\s\-.()]/', '', $typed);
        if (! preg_match('/^\d+$/', $digits)) {
            return ['', 'The contact number may only contain digits after the dialling code.'];
        }

        $country = strtoupper(trim($country));
        if ($country === self::NO_CODE) {
            // a number saved before the codes, kept as it is (or corrected, still without a code)
            if ($current === null || ! self::hasNoCode($current)) {
                return ['', 'Choose the dialling code of the contact number.'];
            }
            if ($typed === trim((string) $current)) {
                return [$typed, null];
            }
            if (strlen($digits) < self::MIN_LOCAL || strlen($digits) > self::MAX_DIGITS) {
                return ['', 'The contact number must have '.self::MIN_LOCAL.' to '.self::MAX_DIGITS.' digits.'];
            }

            return [$digits, null];
        }

        $dial = Countries::dialCode($country);
        if ($dial === '') {
            return ['', 'Choose the dialling code of the contact number from the list.'];
        }

        if (! in_array($dial, ['39', '378', '379'], true)) {
            $digits = preg_replace('/^0+/', '', $digits);
        }

        [$min, $max] = self::LOCAL_LENGTH[$dial] ?? [self::MIN_LOCAL, self::MAX_DIGITS - strlen($dial)];
        if (strlen($digits) < $min || strlen($digits) > $max) {
            return ['', 'After +'.$dial.' the contact number must have '.($min === $max ? $min : $min.' to '.$max).' digits.'];
        }

        return [self::join($country, $digits), null];
    }

    /** A stored number without a dialling code (saved before the codes); a blank one has none either. */
    public static function hasNoCode(?string $stored): bool
    {
        return self::split($stored)[0] === self::NO_CODE;
    }

    /**
     * Limit $query to the rows whose $column is the same number as $number, written with or without
     * its code: "+971501234567" also finds "00971501234567", "971501234567", "0501234567" and
     * "501234567" saved without a code, and a number without a code ("0501234567") also finds the
     * UAE number "+971501234567". Spaces, dashes and brackets of the stored value do not count.
     */
    public static function whereSame(Builder $query, string $column, string $number): Builder
    {
        $number = trim($number);
        $grammar = $query->getGrammar();
        $digitsOf = 'REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE('.$grammar->wrap($column).", ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        [$international, $local] = self::forms($number);

        return $query->where(function ($query) use ($column, $number, $digitsOf, $international, $local) {
            $query->where($column, $number);
            if ($international !== []) {
                $query->orWhereIn(DB::raw($digitsOf), $international);
            }
            if ($local !== []) {
                // only numbers saved without a code: "+501234567" is Belize, not a UAE 50 number
                $query->orWhere(fn ($query) => $query->where($column, 'not like', '+%')->where($column, 'not like', '00%')
                    ->whereIn(DB::raw($digitsOf), $local));
            }
        });
    }

    /**
     * The digit strings a number may be stored as: [with its code ("971…", "00971…"), without it
     * ("50…", "050…")].
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    protected static function forms(string $number): array
    {
        [$country, $local] = self::split($number);
        $local = preg_replace('/\D/', '', $local);

        if ($country === self::NO_CODE) {
            // a local number of the UAE ("050…") is also the +971 one
            $national = preg_match('/^0[1-9]/', $local) ? ltrim($local, '0') : '';

            return [
                $national !== '' ? ['971'.$national, '00971'.$national] : [],
                $local !== '' ? array_values(array_unique([$local, ltrim($local, '0') ?: $local])) : [],
            ];
        }

        $dial = Countries::dialCode($country);
        if ($local === '') {
            return [[], []];
        }

        return [[$dial.$local, '00'.$dial.$local], [$local, '0'.$local]];
    }

    /** The dialling code an international number (digits after "+") starts with; codes are prefix-free. */
    protected static function dialPrefix(string $digits): string
    {
        static $codes = null;
        $codes ??= array_flip(Countries::DIAL_CODES);

        for ($length = 1; $length <= 3; $length++) {
            $dial = substr($digits, 0, $length);
            if (strlen($dial) === $length && isset($codes[$dial])) {
                return $dial;
            }
        }

        return '';
    }
}
