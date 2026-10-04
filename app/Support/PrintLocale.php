<?php

namespace App\Support;

use DateTimeInterface;
use NumberFormatter;

/**
 * Language and country of the printed documents (invoices, bills, vouchers, statements).
 *
 * Both are tbl_config columns chosen on Settings > General (classic /generalset and the
 * panel's General Settings): `print_language` (en | fa) and `country` (AE | AF). English +
 * United Arab Emirates — the defaults — print exactly what the legacy app printed.
 *
 * * Language: every printed label goes through pt(), which returns the English text as is
 *   or its Persian translation from lang/fa/print.php (missing entries fall back to the
 *   English text). Persian pages are right-to-left, use the bundled Vazirmatn font, keep
 *   Latin digits and print dates in the Solar Hijri calendar (pdate()).
 * * Country: only the UAE prints the tax content — the "Tax Invoice" heading, company /
 *   customer / branch TRNs and the Subtotal + VAT lines. Elsewhere (Afghanistan) a document
 *   is a plain "Invoice" and the VAT lines appear only when the document does carry VAT,
 *   so the printed lines always add up to the total. The Arabic captions printed next to
 *   the English ones (فاتورة ضريبية, سند قبض …) are UAE content too: they appear only for
 *   English + UAE.
 */
class PrintLocale
{
    public const LANGUAGES = [
        'en' => 'English',
        'fa' => 'فارسی (Persian)',
    ];

    public const COUNTRIES = [
        'AE' => 'United Arab Emirates',
        'AF' => 'Afghanistan',
    ];

    /** Countries whose printed documents carry the UAE tax content (Tax Invoice, TRN, VAT). */
    public const VAT_COUNTRIES = ['AE'];

    protected const RTL_LANGUAGES = ['fa'];

    /** Persian translations of the printed English texts (lang/fa/print.php), loaded once. */
    protected static ?array $dictionary = null;

    public static function language(): string
    {
        $language = (string) cfg('print_language', 'en');

        return array_key_exists($language, self::LANGUAGES) ? $language : 'en';
    }

    public static function country(): string
    {
        $country = strtoupper((string) cfg('country', 'AE'));

        return array_key_exists($country, self::COUNTRIES) ? $country : 'AE';
    }

    public static function rtl(): bool
    {
        return in_array(self::language(), self::RTL_LANGUAGES, true);
    }

    /** Value of the <html dir> attribute. */
    public static function dir(): string
    {
        return self::rtl() ? 'rtl' : 'ltr';
    }

    /** Does the country print the UAE tax content (Tax Invoice heading, TRNs, VAT lines)? */
    public static function vat(): bool
    {
        return in_array(self::country(), self::VAT_COUNTRIES, true);
    }

    /**
     * Should the Subtotal / VAT lines of a document be printed? Always in a VAT country;
     * elsewhere only when the document carries VAT, so the printed lines add up.
     */
    public static function showVat(mixed $vatAmount = 0): bool
    {
        return self::vat() || abs((float) $vatAmount) >= 0.000001;
    }

    /** The Arabic captions printed next to the English ones (English + UAE only). */
    public static function arabic(): bool
    {
        return self::language() === 'en' && self::vat();
    }

    /**
     * A printed text in the print language. The English text is the key: it is returned
     * unchanged in English (or when no translation exists). :placeholders are replaced in
     * both languages.
     */
    public static function text(string $text, array $replace = []): string
    {
        if (self::language() === 'fa') {
            self::$dictionary ??= (array) trans('print', [], 'fa');
            $text = self::$dictionary[$text] ?? $text;
        }

        if ($replace === []) {
            return $text;
        }

        uksort($replace, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));

        return strtr($text, array_combine(
            array_map(fn ($key) => ':'.$key, array_keys($replace)),
            array_map(fn ($value) => (string) $value, $replace),
        ));
    }

    /**
     * A printed date. English: date($format, strtotime($value)) exactly as the legacy pages
     * did. Persian: the Solar Hijri date as Y/m/d (Latin digits), followed by the time when
     * $format prints one (H:i, or h:i with ق.ظ / ب.ظ for A); a zero or unparsable date is
     * printed as stored.
     */
    public static function date(mixed $value, string $format = 'd/M/Y'): string
    {
        $timestamp = match (true) {
            $value instanceof DateTimeInterface => $value->getTimestamp(),
            is_int($value) => $value,
            default => strtotime((string) $value),
        };

        if (self::language() !== 'fa') {
            return date($format, $timestamp === false ? 0 : $timestamp);
        }

        // A zero date ('0000-00-00', an empty birthday) or garbage is printed as stored.
        if ($timestamp === false || (is_string($value) && str_starts_with($value, '0000-00-00'))) {
            return is_scalar($value) ? (string) $value : '';
        }

        [$jy, $jm, $jd] = self::jalali((int) date('Y', $timestamp), (int) date('n', $timestamp), (int) date('j', $timestamp));

        $out = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);

        if (str_contains($format, 'H')) {
            $out .= ' '.date(str_contains($format, ':s') ? 'H:i:s' : 'H:i', $timestamp);
        } elseif (str_contains($format, 'h') || str_contains($format, 'g')) {
            $out .= ' '.date(str_contains($format, ':s') ? 'h:i:s' : 'h:i', $timestamp);
            if (str_contains($format, 'A') || str_contains($format, 'a')) {
                $out .= ' '.(date('A', $timestamp) === 'AM' ? 'ق.ظ' : 'ب.ظ');
            }
        }

        return $out;
    }

    /** The "amount in words" formatter (NumberFormatter::SPELLOUT) in the print language. */
    public static function spellout(): NumberFormatter
    {
        return new NumberFormatter(self::language(), NumberFormatter::SPELLOUT);
    }

    /**
     * Gregorian → Solar Hijri (Jalali) date, the 33-year arithmetic algorithm of jdf.scr.ir.
     *
     * @return array{0: int, 1: int, 2: int} [year, month, day]
     */
    public static function jalali(int $gy, int $gm, int $gd): array
    {
        $daysBeforeMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $daysBeforeMonth[$gm - 1];

        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            return [$jy, 1 + intdiv($days, 31), 1 + ($days % 31)];
        }

        return [$jy, 7 + intdiv($days - 186, 30), 1 + (($days - 186) % 30)];
    }

    /**
     * The <style> every print layout adds for Persian: the bundled Vazirmatn font for the
     * whole page (it overrides the legacy inline Tahoma / Arial / 'XB Riyaz' fonts, but not the
     * Font Awesome icons of the classic pages), and per-cell text direction (unicode-bidi:
     * plaintext) so Latin data inside the right-to-left page — phone numbers, addresses,
     * "995 Physical stock", "45,280.00 AED" — keeps its own order instead of being reordered
     * ("+971 56 133 0599" would otherwise print as "0599 133 56 971+"). Empty in English, so
     * English pages are unchanged.
     */
    public static function styles(): string
    {
        if (! self::rtl()) {
            return '';
        }

        $regular = asset('fonts/vazirmatn/Vazirmatn-Regular.woff2');
        $bold = asset('fonts/vazirmatn/Vazirmatn-Bold.woff2');

        return <<<HTML
            <style>
                @font-face { font-family: 'Vazirmatn'; src: url('{$regular}') format('woff2'); font-weight: 400; font-display: block; }
                @font-face { font-family: 'Vazirmatn'; src: url('{$bold}') format('woff2'); font-weight: 700; font-display: block; }
                .print-rtl body, .print-rtl body *:not([class*="fa-"]) { font-family: 'Vazirmatn', Tahoma, 'Segoe UI', sans-serif !important; }
                .print-rtl span, .print-rtl td, .print-rtl th, .print-rtl li, .print-rtl .row { unicode-bidi: plaintext; }
            </style>
            HTML;
    }
}
