<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Storage;

/**
 * Every table a tool produces is saved here per conversation as r1, r2, ... (storage/app/private/
 * ai/results/<conversation>/r<n>.json) with ALL its rows. The model only ever sees preview():
 * the columns, the row count, totals worked out here, and the first rows as CSV. Reports are built
 * from the saved rows, so the rows never pass through the model (output tokens are the expensive
 * ones).
 */
class ResultStore
{
    public function __construct(private int $conversationId) {}

    private function dir(): string
    {
        return 'ai/results/'.$this->conversationId;
    }

    /**
     * @param  array<string>  $columns
     * @param  array<int, array<int, mixed>>  $rows  positional rows
     * @return array<string, mixed> the stored result
     */
    public function put(string $title, string $source, array $columns, array $rows, bool $truncated = false): array
    {
        $disk = Storage::disk('local');
        $next = count($disk->files($this->dir())) + 1;

        $blocked = Blocklist::make();
        $keep = [];
        foreach (array_values($columns) as $i => $column) {
            if (! $blocked->nameBlocked((string) $column)) {
                $keep[$i] = (string) $column;
            }
        }
        $mask = AiSettings::hidePersonal();

        $clean = [];
        foreach ($rows as $row) {
            $row = array_values($row);
            $out = [];
            foreach ($keep as $i => $_) {
                $out[] = self::cell($row[$i] ?? null, $mask);
            }
            $clean[] = $out;
        }

        $result = [
            'id' => 'r'.$next,
            'title' => mb_substr($title, 0, 200),
            'source' => $source,
            'columns' => array_values($keep),
            'rows' => $clean,
            'truncated' => $truncated,
            'created_at' => now()->format('Y-m-d H:i:s'),
        ];
        $disk->put($this->dir().'/r'.$next.'.json', json_encode($result, JSON_UNESCAPED_UNICODE));

        return $result;
    }

    public function get(string $id): ?array
    {
        if (! preg_match('/^r\d{1,4}$/', $id)) {
            return null;
        }
        $disk = Storage::disk('local');
        $path = $this->dir().'/'.$id.'.json';

        return $disk->exists($path) ? json_decode((string) $disk->get($path), true) : null;
    }

    public function forgetAll(): void
    {
        Storage::disk('local')->deleteDirectory($this->dir());
    }

    /** What the model reads about a result. */
    public static function preview(array $result, ?int $rows = null): string
    {
        $rows ??= (int) config('ai.limits.preview_rows');
        $count = count($result['rows']);

        $lines = [$result['id'].' "'.$result['title'].'": '.$count.' row'.($count === 1 ? '' : 's').($result['truncated'] ? ' (cut at the row limit)' : '')
            .'; columns: '.implode(', ', $result['columns'])];

        $totals = self::totals($result);
        if ($totals !== []) {
            $parts = [];
            foreach ($totals as $column => [$sum, $min, $max]) {
                $parts[] = $column.' sum '.self::num($sum).' (min '.self::num($min).', max '.self::num($max).')';
            }
            $lines[] = 'numeric: '.implode('; ', $parts);
        }

        if ($count > 0) {
            $lines[] = self::csvLine($result['columns']);
            foreach (array_slice($result['rows'], 0, $rows) as $row) {
                $lines[] = self::csvLine($row);
            }
            if ($count > $rows) {
                $lines[] = '… '.($count - $rows).' more rows saved (use create_report with '.$result['id'].' to show them all).';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Sum / min / max of every column whose values are all numbers (blank cells ignored).
     *
     * @return array<string, array{0: float, 1: float, 2: float}>
     */
    public static function totals(array $result): array
    {
        $out = [];
        foreach ($result['columns'] as $i => $column) {
            $sum = 0.0;
            $min = INF;
            $max = -INF;
            $numbers = 0;
            foreach ($result['rows'] as $row) {
                $value = $row[$i] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
                    continue 2;
                }
                $value = (float) $value;
                $sum += $value;
                $min = min($min, $value);
                $max = max($max, $value);
                $numbers++;
            }
            // ids and years are numbers but summing them means nothing
            if ($numbers > 0 && ! preg_match('/(^id$|_id$|^year$|refnumber|^type$|^branch$|^party$|^account$|barcode|_code$|^key$|karat|purity|rate|_pct$|percent|^method$)/i', (string) $column)) {
                $out[(string) $column] = [$sum, $min, $max];
            }
        }

        return $out;
    }

    private static function cell(mixed $value, bool $mask): mixed
    {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        if (is_float($value)) {
            return round($value, 4);
        }
        if (! is_string($value)) {
            return $value;
        }

        // report rows carry legacy HTML ("1,234.50 <b>AED</b>")
        if (str_contains($value, '<') || str_contains($value, '&')) {
            $value = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)) ?? $value);
        }
        if ($mask) {
            $value = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email hidden]', $value) ?? $value;
            // 9+ digits written like a phone number; dates and times (2026-01-01, 10:30) are not phones
            $value = preg_replace_callback('/(?<![\d.,:\/-])\+?\d[\d \-]{7,}\d(?![\d.,:\/])/', function ($m) {
                $digits = preg_replace('/\D/', '', $m[0]) ?? '';

                return strlen($digits) >= 9 && ! preg_match('/^\d{4}-\d{2}-\d{2}/', $m[0]) ? '[phone hidden]' : $m[0];
            }, $value) ?? $value;
        }

        return mb_strlen($value) > 300 ? mb_substr($value, 0, 299).'…' : $value;
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    private static function csvLine(array $values): string
    {
        return implode(',', array_map(function ($v) {
            $v = is_float($v) ? self::num($v) : (string) ($v ?? '');

            return preg_match('/[",\n]/', $v) ? '"'.str_replace('"', '""', $v).'"' : $v;
        }, $values));
    }
}
