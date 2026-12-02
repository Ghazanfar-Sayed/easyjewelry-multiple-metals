<?php

namespace App\Services\OpeningImport;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * The first sheet of a report exported by the old system (.xls BIFF8, .xlsx, .csv) as plain rows:
 * row number (1-based, as Excel shows it) => [column index (0-based) => trimmed string | float | null].
 * Values only — no formatting, no formulas worked out again. Pure PHP: no database, no Laravel.
 */
final class SheetReader
{
    /** @return array<int, array<int, string|float|null>> */
    public static function rows(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getSheet(0);

        $rows = [];
        foreach ($sheet->toArray(null, false, false, false) as $i => $row) {
            $rows[$i + 1] = array_map(self::value(...), $row);
        }

        return $rows;
    }

    /** A cell as the parsers want it: numbers as float, text trimmed, empty as null. */
    public static function value(mixed $value): string|float|null
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }

        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $text === '' ? null : $text;
    }

    /** A cell as text ('' for none). */
    public static function text(array $row, int $column): string
    {
        $value = $row[$column] ?? null;

        return $value === null ? '' : (is_float($value) ? rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') : (string) $value);
    }

    /** A cell as a number (null for an empty or non-numeric cell). */
    public static function number(array $row, int $column): ?float
    {
        $value = $row[$column] ?? null;
        if (is_float($value) || is_int($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric(str_replace(',', '', $value))) {
            return (float) str_replace(',', '', $value);
        }

        return null;
    }

    /** Round away the floating-point dust the old system leaves (1.1368683772162E-13 → 0). */
    public static function round(?float $value, int $decimals): float
    {
        $rounded = round((float) $value, $decimals);

        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    /** Names compared the way the report repeats them in "Total …" rows. */
    public static function key(string $name): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
    }
}
