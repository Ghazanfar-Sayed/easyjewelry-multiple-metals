<?php

namespace App\Support;

use App\Services\SiteConfig;
use Carbon\CarbonImmutable;

/**
 * Settings › General › Tax › "E-invoicing" (W0 data readiness): what the e-invoices need from the shop
 * and no document holds (PINT-AE terms, provider-neutral) — saved in tbl_config by both settings pages with these rules.
 *
 *  - einvoice_iban: the shop's IBAN, sent with the payment means (PINT-AE IBR-192-AE requires it when the
 *    payment means is 30, credit transfer).
 *  - einvoice_payment_means: the default UNCL 4461 code (IBT-081, EInvoiceCodes::PAYMENT_MEANS; IBR-191-AE).
 *  - einvoice_payment_terms: days; an invoice's due date defaults to its date + N (IBT-009; PINT-AE
 *    IBR-127-AE wants it when an amount is due, an ASP may want it always: EInvoiceProvider::CHECKS).
 *  - einvoice_unit_gram / _piece / _carat: the UN/ECE Rec 20 unit code sent for each kind of quantity.
 *  - einvoice_send_b2c: send walk-in (no TRN) sales and returns to the provider as reporting-only (off by default;
 *    B2C is outside phase 1 of the UAE mandate).
 *
 * No provider credential is here: API keys live in .env (W1), never in the database or a form.
 */
class EInvoiceSettings
{
    /** tbl_config column => default */
    public const DEFAULTS = [
        'einvoice_iban' => '',
        'einvoice_payment_means' => EInvoiceCodes::DEFAULT_PAYMENT_MEANS,
        'einvoice_payment_terms' => 0,
        'einvoice_unit_gram' => 'GRM',
        'einvoice_unit_piece' => 'H87',
        'einvoice_unit_carat' => 'CTM',
        'einvoice_send_b2c' => 0,
    ];

    /** unit column => what it is the code of (form labels, readiness messages) */
    public const UNITS = [
        'einvoice_unit_gram' => 'Gram',
        'einvoice_unit_piece' => 'Piece',
        'einvoice_unit_carat' => 'Carat',
    ];

    /** The longest payment terms accepted (days). */
    public const MAX_TERMS = 365;

    /** The stored settings (defaults for a database without the columns). @return array<string, mixed> */
    public static function all(): array
    {
        $row = app(SiteConfig::class)->row();
        $out = [];
        foreach (self::DEFAULTS as $column => $default) {
            $out[$column] = property_exists($row, $column) && $row->{$column} !== null ? $row->{$column} : $default;
        }
        $out['einvoice_payment_terms'] = (int) $out['einvoice_payment_terms'];
        $out['einvoice_send_b2c'] = (int) $out['einvoice_send_b2c'];

        return $out;
    }

    public static function iban(): string
    {
        return (string) self::all()['einvoice_iban'];
    }

    public static function paymentMeans(): string
    {
        return (string) self::all()['einvoice_payment_means'];
    }

    public static function paymentTerms(): int
    {
        return self::all()['einvoice_payment_terms'];
    }

    public static function sendB2c(): bool
    {
        return self::all()['einvoice_send_b2c'] === 1;
    }

    /** column => code of the three units. @return array<string, string> */
    public static function units(): array
    {
        return array_intersect_key(self::all(), self::UNITS);
    }

    public static function needsIban(?string $paymentMeans = null): bool
    {
        return in_array($paymentMeans ?? self::paymentMeans(), EInvoiceCodes::PAYMENT_MEANS_NEEDING_IBAN, true);
    }

    // ---- the due date ---------------------------------------------------------------------------

    /** The default due date of an invoice dated $date (Y-m-d): date + payment terms. */
    public static function defaultDueDate(?string $date, ?int $terms = null): ?string
    {
        $date = ClosingDate::ymd($date);
        if ($date === null) {
            return null;
        }

        return CarbonImmutable::parse($date)->addDays($terms ?? self::paymentTerms())->format('Y-m-d');
    }

    /**
     * The due date to store for an invoice dated $date (Y-m-d): the typed one (Y-m-d or dd/mm/yyyy), or
     * date + payment terms when blank or not a date.
     */
    public static function dueDate(mixed $input, ?string $date): ?string
    {
        return self::parseDate($input) ?? self::defaultDueDate($date);
    }

    /** Why the typed due date cannot be saved for an invoice dated $date, or null. */
    public static function dueDateError(mixed $input, ?string $date): ?string
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return null;
        }
        $due = self::parseDate($raw);
        if ($due === null) {
            return 'Enter the due date as dd/mm/yyyy, or leave it blank for the invoice date + '.self::paymentTerms().' days.';
        }
        $date = ClosingDate::ymd($date);
        if ($date !== null && $due < $date) {
            return 'The due date cannot be before the invoice date.';
        }

        return null;
    }

    /** Y-m-d of a Y-m-d or dd/mm/yyyy date, or null. */
    public static function parseDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        $value = substr($value, 0, 10);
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

    // ---- the settings form ----------------------------------------------------------------------

    /**
     * The posted settings as tbl_config columns, or the first error as [field, message]. A key the form
     * did not send keeps the stored value.
     *
     * @param  array<string, mixed>  $input  keyed by column name
     * @return array{0: array<string, mixed>|null, 1: array{field: string, message: string}|null}
     */
    public static function fromInput(array $input): array
    {
        $stored = self::all();
        $value = fn (string $column) => array_key_exists($column, $input) ? $input[$column] : $stored[$column];

        $iban = strtoupper(preg_replace('/\s+/', '', (string) $value('einvoice_iban')));
        if ($iban !== '' && ! self::validIban($iban)) {
            return [null, ['field' => 'einvoice_iban', 'message' => 'The IBAN is not valid (for the UAE: AE + 21 digits, e.g. AE07 0331 2345 6789 0123 456).']];
        }

        $means = trim((string) $value('einvoice_payment_means'));
        if (! isset(EInvoiceCodes::PAYMENT_MEANS[$means])) {
            return [null, ['field' => 'einvoice_payment_means', 'message' => 'Choose the payment means from the list.']];
        }

        $terms = trim((string) $value('einvoice_payment_terms'));
        if ($terms === '') {
            $terms = '0';
        }
        if (! ctype_digit($terms) || (int) $terms > self::MAX_TERMS) {
            return [null, ['field' => 'einvoice_payment_terms', 'message' => 'The payment terms are a number of days from 0 to '.self::MAX_TERMS.'.']];
        }

        $values = [
            'einvoice_iban' => $iban,
            'einvoice_payment_means' => $means,
            'einvoice_payment_terms' => (int) $terms,
        ];

        foreach (self::UNITS as $column => $label) {
            $code = strtoupper(trim((string) $value($column)));
            if (! isset(EInvoiceCodes::UNIT_CODES[$code])) {
                return [null, ['field' => $column, 'message' => 'Choose the unit code of '.strtolower($label).' from the list.']];
            }
            $values[$column] = $code;
        }

        $values['einvoice_send_b2c'] = filter_var($value('einvoice_send_b2c'), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        return [$values, null];
    }

    /** ISO 13616: 2 letters, 2 check digits, up to 30 letters/digits, mod 97 = 1; a UAE IBAN is 23 characters. */
    public static function validIban(string $iban): bool
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban));
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{1,30}$/', $iban) || (str_starts_with($iban, 'AE') && strlen($iban) !== 23)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }
        $mod = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $mod = (int) (($mod.$chunk) % 97);
        }

        return $mod === 1;
    }
}
