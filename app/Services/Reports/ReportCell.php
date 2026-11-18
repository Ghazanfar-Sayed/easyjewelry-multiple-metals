<?php

namespace App\Services\Reports;

/**
 * One cell of an exported report (ReportFile): the text the page shows and, when that text is a figure,
 * the number itself and its Excel number format, so a spreadsheet can add it up. A report page's cell
 * is HTML ("1,234.50 <b>AED</b>", "<b>TOTAL</b>"); fromHtml() turns it into this.
 */
final class ReportCell
{
    public function __construct(
        public readonly string $text,
        public readonly ?float $number = null,
        public readonly ?string $format = null,
        public readonly bool $bold = false,
    ) {}

    /** A plain value of a row (string, number, null) as a cell. */
    public static function of(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return new self(is_float($value) ? number_format($value, 2, '.', '') : (string) $value, (float) $value, is_float($value) ? '#,##0.00' : null);
        }

        return self::figure(trim((string) $value));
    }

    /** A cell as the page prints it: tags stripped, entities decoded, a figure recognised. */
    public static function fromHtml(string $html): self
    {
        $bold = (bool) preg_match('#^\s*<(b|strong)\b[^>]*>.*</\1>\s*$#is', $html)
            && ! preg_match('#</(b|strong)>.*<(b|strong)\b#is', $html);
        $text = preg_replace('#<br\s*/?>#i', "\n", $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = trim(implode("\n", array_filter(array_map(fn ($line) => trim((string) preg_replace('/[ \t\r]+/u', ' ', $line)), explode("\n", $text)), fn ($line) => $line !== '')));

        return self::figure($text, $bold);
    }

    /**
     * The text, and its number when it is one: "1,234.50", "-12.345 g", "1,200 AED", "15 %". Codes
     * that only look like numbers stay text: a leading zero ("00123"), or more than 15 digits.
     */
    public static function figure(string $text, bool $bold = false): self
    {
        if (! preg_match('/^(-?)(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d+))?(?:\s?(%|[A-Za-z]{1,6}(?:\(s\))?))?$/', $text, $m)) {
            return new self($text, null, null, $bold);
        }
        $digits = str_replace(',', '', $m[2]);
        if ((strlen($digits) > 1 && $digits[0] === '0') || strlen($digits) > 15) {
            return new self($text, null, null, $bold);
        }
        $decimals = strlen($m[3] ?? '');
        $unit = $m[4] ?? '';
        $number = (float) ($m[1].$digits.($decimals ? '.'.$m[3] : ''));
        $grouped = str_contains($m[2], ',') || $decimals > 0 || $unit !== '';
        $format = $grouped ? '#,##0'.($decimals ? '.'.str_repeat('0', $decimals) : '') : null;
        if ($unit !== '') {
            $format .= $unit === '%' ? '" %"' : '" '.$unit.'"';
        }

        return new self($text, $number, $format, $bold);
    }
}
