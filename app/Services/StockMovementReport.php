<?php

namespace App\Services;

use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port — "Reports > Stock Movement", shared by the Classic page (/stockmovement,
 * Pages\StockmovementController) and the Filament page (Reports\StockMovement): the stock of a period in
 * pieces and grams — Opening, Inward, Outward and Closing, each with pieces, gross, stone, net and pure
 * weight — one line per karat (default), item category or item, a total per metal and a grand total.
 *
 * The figures are the Stock Ledger's (StockLedgerService::summary(): barcoded pieces and non-barcoded
 * items, voided documents left out, a branch transfer internal across all branches), only grouped, so the
 * two reports always agree. Stone weight is the stones inside the gross weight (App\Support\Stones) and
 * net weight = gross − stone. Pure weight is the one stored on the documents, never worked out here.
 *
 * Grams of different metals are never added: the grand total shows them only when one metal is listed.
 */
class StockMovementReport
{
    /** ?group => the heading of the first column */
    public const GROUPS = ['karat' => 'Karat', 'category' => 'Item Category', 'item' => 'Item'];

    public const KINDS = ['barcoded' => 'Barcoded', 'nonbarcoded' => 'Non-barcoded'];

    /** bucket of the Stock Ledger => heading */
    public const BUCKETS = ['opening' => 'Opening', 'in' => 'Inward', 'out' => 'Outward', 'closing' => 'Closing'];

    /** metric => heading */
    public const METRICS = ['qty' => 'Pcs', 'gweight' => 'Gross', 'sweight' => 'Stone', 'nweight' => 'Net', 'pweight' => 'Pure'];

    /** A figure this close to zero counts as zero. */
    protected const EPSILON = 0.0000005;

    public function __construct(protected StockLedgerService $ledger) {}

    /**
     * @param  string|null  $from  Y-m-d, null = from the beginning
     * @param  string|null  $to  Y-m-d, null = no end
     * @param  int|null  $branch  a branch id, null = every branch (pass it through StockLedgerService::branchFor())
     * @param  int|null  $metal  a metal type id, null = every metal
     * @return array{from: ?string, to: ?string, branch_id: ?int, branch: string, metal_id: ?int, metal: string, group: string, one_metal: bool, metals: list<array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function build(?string $from, ?string $to, ?int $branch, ?int $metal = null, ?string $group = null, ?string $kind = null): array
    {
        $group = isset(self::GROUPS[$group]) ? $group : 'karat';
        $metalOptions = Metal::options();
        if ($metal !== null && ! isset($metalOptions[$metal])) {
            $metal = null;
        }

        $summary = $this->ledger->summary($from, $to, $branch, [
            'kind' => isset(self::KINDS[$kind]) ? $kind : null,
            'metal' => $metal,
            'hide_inactive' => true,
        ]);

        $items = DB::table('tbl_item')->get(['id', 'item_code', 'description', 'category_id', 'metal_type_id'])->keyBy('id');
        $categories = $group === 'category' ? DB::table('tbl_item_category')->pluck('name', 'id')->all() : [];

        $lines = [];
        foreach ($summary['rows'] as $row) {
            $item = $items[$row['item_id']] ?? null;
            $metalId = Metal::normalise($item->metal_type_id ?? null, $metalOptions);

            [$key, $label, $description] = match ($group) {
                'item' => [(string) $row['item_id'], $row['item_code'], trim((string) ($item->description ?? ''))],
                'category' => isset($categories[(int) ($item->category_id ?? 0)])
                    ? [(string) $item->category_id, trim((string) $categories[$item->category_id]), '']
                    : ['', 'No category', ''],
                default => [$row['karat'], self::karatLabel($row['karat']), ''],
            };

            $line = &$lines[$metalId]['k'.$key];
            $line ??= ['key' => $key, 'label' => $label, 'description' => $description] + self::blank();
            self::add($line, $row);
            unset($line);
        }

        // Gold first, then the metals in Metal::options() order; the lines by their label
        $metals = [];
        $grand = self::blank();
        foreach ($metalOptions as $metalId => $name) {
            if (! isset($lines[$metalId])) {
                continue;
            }
            $rows = array_values($lines[$metalId]);
            // "No category" / "No karat" last
            usort($rows, fn (array $a, array $b) => (($a['key'] === '') <=> ($b['key'] === '')) ?: strnatcasecmp($a['label'], $b['label']));

            $totals = self::blank();
            foreach ($rows as $row) {
                self::add($totals, $row);
            }
            self::add($grand, $totals);
            $metals[] = ['metal_id' => (int) $metalId, 'metal' => (string) $name, 'lines' => $rows, 'totals' => $totals];
        }

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => $branch,
            'branch' => $summary['branch'],
            'metal_id' => $metal,
            'metal' => $metal === null ? 'All metals' : (string) $metalOptions[$metal],
            'group' => $group,
            'one_metal' => count($metals) <= 1,
            'metals' => $metals,
            'totals' => $grand,
        ];
    }

    /**
     * The report as flat lines for a table (both UIs and the exports): kind is metal (heading), line,
     * metal_total or grand_total; the figures are "<bucket>_<metric>" floats, null where nothing is shown.
     *
     * @return list<array<string, mixed>>
     */
    public static function lines(array $report): array
    {
        $figures = function (?array $buckets, bool $grams = true): array {
            $out = [];
            foreach (array_keys(self::BUCKETS) as $bucket) {
                foreach (array_keys(self::METRICS) as $metric) {
                    $out[$bucket.'_'.$metric] = $buckets === null || (! $grams && $metric !== 'qty') ? null : $buckets[$bucket][$metric];
                }
            }

            return $out;
        };

        $out = [];
        foreach ($report['metals'] as $metal) {
            $base = ['metal_id' => $metal['metal_id'], 'key' => null, 'description' => ''];
            $out[] = ['kind' => 'metal', 'label' => $metal['metal']] + $base + $figures(null);
            foreach ($metal['lines'] as $line) {
                $out[] = ['kind' => 'line', 'label' => $line['label'], 'key' => $line['key'], 'description' => $line['description']] + $base + $figures($line);
            }
            $out[] = ['kind' => 'metal_total', 'label' => 'Total '.$metal['metal']] + $base + $figures($metal['totals']);
        }

        if ($report['metals'] !== []) {
            $out[] = ['kind' => 'grand_total', 'label' => 'GRAND TOTAL', 'metal_id' => null, 'key' => null, 'description' => '']
                + $figures($report['totals'], $report['one_metal']);
        }

        return $out;
    }

    /**
     * A figure as both pages show it: '' for a heading, and for a zero that is not an opening / closing
     * weight, so the movements of the period stand out.
     */
    public static function format(string $column, ?float $value): string
    {
        [$bucket, $metric] = explode('_', $column, 2);
        if ($value === null || (self::isZero($value) && (in_array($bucket, ['in', 'out'], true) || $metric === 'qty'))) {
            return '';
        }

        return number_format(self::isZero($value) ? 0.0 : $value, $metric === 'qty' ? 0 : (int) cfg('weight_accuracy'));
    }

    /**
     * The Stock Ledger query of a line (its pieces and items behind the figures), null when the ledger has
     * no filter for it (a category, an empty karat, a total).
     *
     * @return array<string, int|string>|null
     */
    public static function ledgerQuery(array $report, array $line, ?string $kind = null): ?array
    {
        if ($line['kind'] !== 'line' || (string) $line['key'] === '' || ! in_array($report['group'], ['karat', 'item'], true)) {
            return null;
        }

        return array_filter([
            'period' => $report['from'] === null && $report['to'] === null ? 'all' : 'custom',
            'fromdate' => $report['from'] ? date('d/m/Y', strtotime($report['from'])) : null,
            'todate' => $report['to'] ? date('d/m/Y', strtotime($report['to'])) : null,
            'branch' => $report['branch_id'],
            'kind' => isset(self::KINDS[$kind]) ? $kind : null,
            $report['group'] => $line['key'],
            'metal' => $line['metal_id'],
        ], fn ($value) => $value !== null && $value !== '');
    }

    public static function isZero(?float $value): bool
    {
        return abs((float) $value) < self::EPSILON;
    }

    /** "22" => "22K"; "24-995" and anything that is not a plain number stay as they are. */
    protected static function karatLabel(string $karat): string
    {
        return match (true) {
            $karat === '' => 'No karat',
            is_numeric($karat) => $karat.'K',
            default => $karat,
        };
    }

    /** @return array<string, array<string, float>> bucket => metric => 0.0 */
    protected static function blank(): array
    {
        return array_fill_keys(array_keys(self::BUCKETS), array_fill_keys(array_keys(self::METRICS), 0.0));
    }

    /** Add the buckets of a ledger row, a line or a total; the net weight always follows from gross − stone. */
    protected static function add(array &$into, array $from): void
    {
        foreach (array_keys(self::BUCKETS) as $bucket) {
            foreach (['qty', 'gweight', 'sweight', 'pweight'] as $metric) {
                $into[$bucket][$metric] += (float) $from[$bucket][$metric];
            }
            $into[$bucket]['nweight'] = $into[$bucket]['gweight'] - $into[$bucket]['sweight'];
        }
    }
}
