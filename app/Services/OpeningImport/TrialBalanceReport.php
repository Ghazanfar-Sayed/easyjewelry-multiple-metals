<?php

namespace App\Services\OpeningImport;

use RuntimeException;

/**
 * The old system's "Trial Balance Report" (With Grouping, AccountWise; with or without zero
 * balances) read into a tree of groups and accounts.
 *
 * Layout (the column numbers can be changed with $columns):
 *   header row: "Code" | "Description" | … | "FC Curr." | "FC Amount" | "Amount In AED" | "Gold In GMS" | "Silver In GMS"
 *   then a Debit / Credit row, then the data:
 *   - a GROUP row: a code and a name, no currency and no figures (AST ASSETS, 100000 FIXED ASSETS AT COST …);
 *   - an ACCOUNT (leaf) row: a code, a name, the FC currency and its figures (Debit / Credit in AED,
 *     gold grams, silver grams);
 *   - "Total <group name>" closes the group (its reported totals are kept and checked);
 *   - "Total" and "Difference" end the report (the grand total's Credit is printed negative).
 *
 * A group row that never gets its "Total" (an account printed without currency or figures) is turned
 * back into an account of its parent. Every figure is rounded (AED 2 decimals, grams 3) so the
 * floating-point dust of the old system (1.1368683772162E-13 g) reads as 0.
 *
 * Pure PHP (no database), so it can be tested on a synthetic sheet.
 */
final class TrialBalanceReport
{
    /** measure => [debit column, credit column, decimals] */
    public const MEASURES = [
        'aed' => [7, 8, 2],
        'gold' => [9, 10, 3],
        'silver' => [11, 12, 3],
    ];

    public const DEFAULT_COLUMNS = ['code' => 0, 'name' => 1, 'fc_currency' => 5, 'fc_amount' => 6];

    public string $company = '';

    /** Y-m-d of "As on Date: dd/mm/yyyy" (end of that day), '' when the report has none. */
    public string $asOn = '';

    /** "With Zero Balance :Yes" — the detailed report lists every account. */
    public bool $withZero = false;

    /**
     * @var array<int, array{id: int, kind: string, code: string, name: string, row: int, parent: ?int, depth: int,
     *     children: list<int>, currency: ?string, fc_amount: ?float, figures: array<string, array{dr: float, cr: float}>,
     *     reported: ?array<string, array{dr: float, cr: float}>}>
     */
    public array $nodes = [];

    /** @var list<int> */
    public array $roots = [];

    /** @var array<string, array{dr: float, cr: float}> */
    public array $grandTotal = [];

    /** @var array<string, float> */
    public array $difference = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @param array<string, int> $columns */
    public function __construct(private readonly array $columns = self::DEFAULT_COLUMNS, private readonly array $measures = self::MEASURES) {}

    public static function fromFile(string $path): self
    {
        return (new self)->parse(SheetReader::rows($path));
    }

    /** @param array<int, array<int, string|float|null>> $rows */
    public function parse(array $rows): self
    {
        $start = null;
        foreach ($rows as $n => $row) {
            $first = SheetReader::text($row, $this->columns['code']);
            $line = implode(' ', array_filter(array_map(fn ($v) => is_string($v) ? $v : null, $row)));

            if ($this->company === '' && $line !== '' && $start === null && ! str_contains(strtolower($line), 'trial balance')) {
                $this->company = $line;
            }
            if (preg_match('/As on Date\s*:\s*(\d{1,2})\/(\d{1,2})\/(\d{4})/i', $line, $m)) {
                $this->asOn = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            if (preg_match('/With Zero Balance\s*:\s*(Yes|No)/i', $line, $m)) {
                $this->withZero = strcasecmp($m[1], 'Yes') === 0;
            }
            if (strcasecmp($first, 'Code') === 0) {
                $start = $n + 2; // the Debit / Credit row follows the header

                break;
            }
        }

        if ($start === null) {
            throw new RuntimeException('Not a trial balance report: no "Code" header row found.');
        }

        $stack = [];
        $id = 0;
        foreach ($rows as $n => $row) {
            if ($n < $start) {
                continue;
            }

            $code = SheetReader::text($row, $this->columns['code']);
            $name = SheetReader::text($row, $this->columns['name']);
            $currency = SheetReader::text($row, $this->columns['fc_currency']);
            $figures = $this->figures($row);
            $hasFigures = $this->hasNumbers($row);

            if ($code === '' && $name === '') {
                continue;
            }

            if ($code === '' && strcasecmp($name, 'Difference') === 0) {
                foreach ($figures as $measure => $pair) {
                    $this->difference[$measure] = SheetReader::round($pair['dr'] - $pair['cr'], $this->measures[$measure][2]);
                }

                continue;
            }

            if ($code === '' && strcasecmp($name, 'Total') === 0) {
                $this->grandTotal = $figures;

                continue;
            }

            if ($code === '' && preg_match('/^Total\s+(.+)$/i', $name, $m)) {
                $this->close($stack, SheetReader::key($m[1]), $figures, $n);

                continue;
            }

            if ($code === '') {
                $this->warnings[] = "Row {$n}: a line without a code was skipped ({$name}).";

                continue;
            }

            $parent = $stack === [] ? null : end($stack);
            $node = [
                'id' => ++$id,
                'kind' => ($currency !== '' || $hasFigures) ? 'leaf' : 'group',
                'code' => $code,
                'name' => $name,
                'row' => $n,
                'parent' => $parent,
                'depth' => count($stack),
                'children' => [],
                'currency' => $currency !== '' ? $currency : null,
                'fc_amount' => SheetReader::number($row, $this->columns['fc_amount']),
                'figures' => $figures,
                'reported' => null,
            ];
            $this->nodes[$id] = $node;

            if ($parent === null) {
                $this->roots[] = $id;
            } else {
                $this->nodes[$parent]['children'][] = $id;
            }
            if ($node['kind'] === 'group') {
                $stack[] = $id;
            }
        }

        foreach ($stack as $open) {
            $this->warnings[] = "Group {$this->nodes[$open]['code']} {$this->nodes[$open]['name']} has no Total row.";
        }

        $this->checkTotals();

        return $this;
    }

    /** "Total <name>": close that group; groups above it that were never closed were accounts. */
    private function close(array &$stack, string $key, array $figures, int $row): void
    {
        $found = null;
        for ($i = count($stack) - 1; $i >= 0; $i--) {
            if (SheetReader::key($this->nodes[$stack[$i]]['name']) === $key) {
                $found = $i;

                break;
            }
        }

        if ($found === null) {
            $this->warnings[] = "Row {$row}: \"Total {$key}\" closes no open group.";

            return;
        }

        while (count($stack) - 1 > $found) {
            $orphan = array_pop($stack);
            $this->nodes[$orphan]['kind'] = 'leaf';
            $this->warnings[] = "Row {$this->nodes[$orphan]['row']}: {$this->nodes[$orphan]['code']} {$this->nodes[$orphan]['name']} has no Total — read as an account.";
            // its children (if any) belong to its parent
            $up = $this->nodes[$orphan]['parent'];
            foreach ($this->nodes[$orphan]['children'] as $child) {
                $this->nodes[$child]['parent'] = $up;
                if ($up === null) {
                    $this->roots[] = $child;
                } else {
                    $this->nodes[$up]['children'][] = $child;
                }
            }
            $this->nodes[$orphan]['children'] = [];
        }

        $group = array_pop($stack);
        $this->nodes[$group]['reported'] = $figures;
    }

    /** @return array<string, array{dr: float, cr: float}> */
    private function figures(array $row): array
    {
        $figures = [];
        foreach ($this->measures as $measure => [$dr, $cr, $decimals]) {
            // the grand total prints its Credit negative
            $figures[$measure] = [
                'dr' => SheetReader::round(abs((float) SheetReader::number($row, $dr)), $decimals),
                'cr' => SheetReader::round(abs((float) SheetReader::number($row, $cr)), $decimals),
            ];
        }

        return $figures;
    }

    private function hasNumbers(array $row): bool
    {
        foreach ($this->measures as [$dr, $cr]) {
            if (SheetReader::number($row, $dr) !== null || SheetReader::number($row, $cr) !== null) {
                return true;
            }
        }

        return false;
    }

    /** Each group's reported total against the sum of its accounts, and the grand total. */
    private function checkTotals(): void
    {
        foreach ($this->nodes as $node) {
            if ($node['kind'] !== 'group' || $node['reported'] === null) {
                continue;
            }
            $sum = $this->sum($node['id']);
            foreach ($this->measures as $measure => [, , $decimals]) {
                $net = SheetReader::round($sum[$measure]['dr'] - $sum[$measure]['cr'], $decimals);
                $reported = SheetReader::round($node['reported'][$measure]['dr'] - $node['reported'][$measure]['cr'], $decimals);
                if (abs($net - $reported) > 10 ** -$decimals) {
                    $this->warnings[] = "Group {$node['code']} {$node['name']}: {$measure} accounts add up to {$net}, the report says {$reported}.";
                }
            }
        }

        if ($this->grandTotal !== []) {
            $sum = $this->sumOf($this->leaves());
            foreach ($this->measures as $measure => [, , $decimals]) {
                foreach (['dr', 'cr'] as $side) {
                    if (abs($sum[$measure][$side] - $this->grandTotal[$measure][$side]) > 10 ** -$decimals * 5) {
                        $this->warnings[] = "Grand total {$measure} {$side}: accounts add up to {$sum[$measure][$side]}, the report says {$this->grandTotal[$measure][$side]}.";
                    }
                }
            }
        }
    }

    /** @return list<int> every account (leaf) id, in report order */
    public function leaves(?int $under = null): array
    {
        if ($under === null) {
            return array_values(array_map(fn ($n) => $n['id'], array_filter($this->nodes, fn ($n) => $n['kind'] === 'leaf')));
        }

        $ids = [];
        foreach ($this->nodes[$under]['children'] as $child) {
            if ($this->nodes[$child]['kind'] === 'leaf') {
                $ids[] = $child;
            } else {
                array_push($ids, ...$this->leaves($child));
            }
        }

        return $ids;
    }

    /** @return array<string, array{dr: float, cr: float}> the accounts below a group, gross Debit and Credit */
    public function sum(int $group): array
    {
        return $this->sumOf($this->leaves($group));
    }

    /** @param list<int> $ids @return array<string, array{dr: float, cr: float}> */
    public function sumOf(array $ids): array
    {
        $sum = [];
        foreach ($this->measures as $measure => [, , $decimals]) {
            $dr = 0.0;
            $cr = 0.0;
            foreach ($ids as $id) {
                $dr += $this->nodes[$id]['figures'][$measure]['dr'];
                $cr += $this->nodes[$id]['figures'][$measure]['cr'];
            }
            $sum[$measure] = ['dr' => round($dr, $decimals), 'cr' => round($cr, $decimals)];
        }

        return $sum;
    }

    /** Signed balance of an account, Debit positive. */
    public function net(int $id, string $measure): float
    {
        $f = $this->nodes[$id]['figures'][$measure];

        return SheetReader::round($f['dr'] - $f['cr'], $this->measures[$measure][2]);
    }

    public function hasBalance(int $id): bool
    {
        foreach (array_keys($this->measures) as $measure) {
            if ($this->net($id, $measure) != 0.0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> the ancestors of a node, the root first */
    public function ancestors(int $id): array
    {
        $chain = [];
        for ($p = $this->nodes[$id]['parent']; $p !== null; $p = $this->nodes[$p]['parent']) {
            array_unshift($chain, $p);
        }

        return $chain;
    }

    /** The code of the top group (AST, LIA, CAP, REV, EXP …) a node sits in. */
    public function topCode(int $id): string
    {
        $chain = $this->ancestors($id);

        return $this->nodes[$chain[0] ?? $id]['code'];
    }

    /** @return list<string> */
    public function measureNames(): array
    {
        return array_keys($this->measures);
    }

    public function decimals(string $measure): int
    {
        return $this->measures[$measure][2];
    }

    /** code => leaf id (the first one when a code repeats). */
    public function leafByCode(): array
    {
        $map = [];
        foreach ($this->leaves() as $id) {
            $map[$this->nodes[$id]['code']] ??= $id;
        }

        return $map;
    }
}
