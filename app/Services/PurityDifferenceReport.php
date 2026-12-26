<?php

namespace App\Services;

use App\Support\Metal;
use App\Support\PurityDifference;
use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;

/**
 * "Reports > Purity Difference", shared by the Classic page (/puritydifference, Pages\PuritydifferenceController)
 * and the Filament page (Reports\PurityDifference): every purchase line, and purchase return line, that was bought
 * at another purity than the item's standard one (App\Support\PurityDifference), with both purities, both pure
 * weights and what is between them.
 *
 * It is the detail behind the "Purity Difference" line of the trial balance and the P&L: + is a loss (bought above
 * the standard purity), − a gain, and a purchase return is counted the other way round because it takes its part
 * back. The money, in the base currency, is on Fix documents only. Voided documents are left out.
 *
 * Grams of different metals are never added: with several metals listed the grand total shows the money only.
 */
class PurityDifferenceReport
{
    /** figure => heading, in the order of the columns */
    public const FIGURES = [
        'net' => 'Net Weight',
        'standard_purity' => 'Standard Purity',
        'purity' => 'Actual Purity',
        'purity_gap' => 'Difference',
        'standard_pweight' => 'Standard Pure Wt.',
        'pweight' => 'Actual Pure Wt.',
        'diff' => 'Purity Diff.',
        'amount' => 'Amount',
    ];

    /** The figures that are added up. */
    public const SUMS = ['net', 'standard_pweight', 'pweight', 'diff', 'amount'];

    private const DOCUMENTS = [
        'bill' => ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', 'billrefnumber', 'Purchase', 1],
        'purchase_return' => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 'purchasereturnrefnumber', 'Purchase Return', -1],
    ];

    /**
     * @param  string|null  $from  Y-m-d, null = from the beginning
     * @param  string|null  $to  Y-m-d, null = no end
     * @param  int|null  $branch  a branch id, null = every branch (pass it through StockLedgerService::branchFor())
     * @param  int|null  $metal  a metal type id, null = every metal
     * @return array{from: ?string, to: ?string, branch_id: ?int, branch: string, metal_id: ?int, metal: string, rows: list<array<string, mixed>>, totals: array<int, array<string, mixed>>, grand: array<string, float>}
     */
    public function build(?string $from, ?string $to, ?int $branch, ?int $metal = null): array
    {
        $metals = Metal::options();
        if ($metal !== null && ! isset($metals[$metal])) {
            $metal = null;
        }

        $rows = [];
        foreach (array_keys(self::DOCUMENTS) as $doc) {
            foreach ($this->documentLines($doc, $from, $to, $branch) as $line) {
                $row = $this->row($doc, $line, $metals);
                if ($metal === null || $row['metal_id'] === $metal) {
                    $rows[] = $row;
                }
            }
        }
        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['doc'], $a['doc_id'], $a['line_id']] <=> [$b['date'], $b['doc'], $b['doc_id'], $b['line_id']]);

        $grand = array_fill_keys(self::SUMS, 0.0);
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['metal_id']] ??= ['metal' => (string) ($metals[$row['metal_id']] ?? '')] + $grand;
            foreach (self::SUMS as $figure) {
                $totals[$row['metal_id']][$figure] += $row[$figure];
            }
        }
        foreach ($totals as $total) {
            foreach (self::SUMS as $figure) {
                $grand[$figure] += $total[$figure];
            }
        }
        ksort($totals);

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => $branch,
            'branch' => $branch === null ? 'All branches' : (string) DB::table('tbl_branch')->where('id', $branch)->value('name'),
            'metal_id' => $metal,
            'metal' => $metal === null ? (count($metals) > 1 ? 'All metals' : (string) reset($metals)) : (string) $metals[$metal],
            'rows' => $rows,
            'totals' => $totals,
            'grand' => $grand,
        ];
    }

    /**
     * The lines with a difference of one document, for its own page: as they stand on it, a return's not turned round.
     * The amount is in the document's currency.
     *
     * @param  string  $doc  bill / purchase_return
     * @return list<array<string, mixed>>
     */
    public function document(string $doc, int $id): array
    {
        $rows = [];
        foreach ($this->documentLines($doc, null, null, null, $id) as $line) {
            $rows[] = array_merge($this->row($doc, $line, Metal::options()), [
                'net' => PurityDifference::netWeight((array) $line),
                'standard_pweight' => PurityDifference::stockWeight($line),
                'pweight' => (float) $line->pweight,
                'diff' => (float) $line->purity_diff,
                'amount' => (float) $line->purity_diff_value,
            ]);
        }

        return $rows;
    }

    /**
     * The report as flat lines for a table (both UIs and the exports): kind is line, metal_total or grand_total; a
     * figure is null where nothing is shown.
     *
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    public static function lines(array $report): array
    {
        $out = array_map(fn (array $row): array => ['kind' => 'line'] + $row, $report['rows']);
        if ($out === []) {
            return [];
        }

        $blank = array_fill_keys(array_keys($out[0]), null);
        $severalMetals = count($report['totals']) > 1;
        if ($severalMetals) {
            foreach ($report['totals'] as $metalId => $total) {
                $out[] = array_merge($blank, ['kind' => 'metal_total', 'number' => 'Total '.$total['metal'], 'metal_id' => $metalId], array_intersect_key($total, array_flip(self::SUMS)));
            }
        }
        $out[] = array_merge($blank, ['kind' => 'grand_total', 'number' => 'GRAND TOTAL'], $severalMetals ? ['amount' => $report['grand']['amount']] : $report['grand']);

        return $out;
    }

    /** The line under the lines of document(). */
    public static function documentNote(string $doc): string
    {
        return $doc === 'purchase_return'
            ? 'The supplier is debited the actual pure weight, the stock gives the standard one back.'
            : 'The supplier is owed the actual pure weight, the stock got the standard one.';
    }

    /** A figure as both pages show it: '' where there is none, and for the money of an Unfix line. */
    public static function format(string $figure, ?float $value): string
    {
        return match (true) {
            $value === null => '',
            in_array($figure, ['standard_purity', 'purity', 'purity_gap'], true) => ($value < 0 ? '-' : '').PurityDifference::format(abs($value)),
            $figure === 'amount' => round($value, 6) == 0.0 ? '' : number_format($value, (int) cfg('amount_accuracy')),
            default => number_format(round($value, 6) == 0.0 ? 0.0 : $value, (int) cfg('weight_accuracy')),
        };
    }

    /** @return iterable<object> the lines with a difference of one kind of document */
    private function documentLines(string $doc, ?string $from, ?string $to, ?int $branch, ?int $id = null): iterable
    {
        [$header, $lines, $ref, $type, $number] = self::DOCUMENTS[$doc];

        return VoidedDocument::notVoided(DB::table($lines.' as d')->join($header.' as h', 'h.id', '=', 'd.'.$ref), 'h')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'h.party')
            ->where(fn ($q) => $q->where('d.purity_diff', '<>', 0)->orWhere('d.purity_diff_value', '<>', 0))
            ->when($from !== null, fn ($q) => $q->where('h.date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('h.date', '<=', $to))
            ->when($branch !== null, fn ($q) => $q->where('h.branch', $branch))
            ->when($id !== null, fn ($q) => $q->where('h.id', $id))
            ->orderBy('d.id')
            ->get([
                'd.id as line_id', 'h.id as doc_id', 'h.date', 'h.'.$type.' as type', 'h.'.$number.' as refnumber', 'h.exchangerate', 'p.party_name as party',
                'i.item_code', 'i.karat', 'i.metal_type_id', 'd.description', 'd.gweight', 'd.stone_weight', 'd.purity', 'd.pweight',
                'd.standard_purity', 'd.purity_diff', 'd.purity_diff_value',
            ]);
    }

    /**
     * @param  array<int, string>  $metals
     * @return array<string, mixed>
     */
    private function row(string $doc, object $line, array $metals): array
    {
        $sign = self::DOCUMENTS[$doc][6];
        $fix = (int) $line->type === 2;

        return [
            'doc' => $doc,
            'doc_id' => (int) $line->doc_id,
            'line_id' => (int) $line->line_id,
            'date' => (string) $line->date,
            'number' => (string) $line->doc_id,
            'refnumber' => trim((string) $line->refnumber),
            'type' => self::DOCUMENTS[$doc][5].' — '.($fix ? 'Fix' : 'Unfix'),
            'party' => trim((string) $line->party),
            'item_code' => trim((string) $line->item_code),
            'description' => trim((string) $line->description),
            'karat' => trim((string) $line->karat),
            'metal_id' => Metal::normalise($line->metal_type_id, $metals),
            'net' => $sign * PurityDifference::netWeight((array) $line),
            'standard_purity' => (float) $line->standard_purity,
            'purity' => (float) $line->purity,
            'purity_gap' => (float) $line->purity - (float) $line->standard_purity,
            'standard_pweight' => $sign * PurityDifference::stockWeight($line),
            'pweight' => $sign * (float) $line->pweight,
            'diff' => $sign * (float) $line->purity_diff,
            'amount' => $sign * (float) $line->purity_diff_value * ($line->exchangerate === null ? 1.0 : (float) $line->exchangerate),
        ];
    }
}
