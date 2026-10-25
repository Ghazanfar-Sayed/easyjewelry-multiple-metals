<?php

namespace App\Services\GoldLedger\Reports;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * What the Gold Trading P&L and the Making P&L share: a statement (one row per event kind) and
 * the detail lines of the realised events in a period, and the drill-down from one event to the
 * cost layers it consumed. Everything is read from tbl_ledger_event / _allocation / _layer —
 * the posted results, never recomputed — so a report is reproducible from the ledger alone.
 */
abstract class EventReport
{
    /** @return list<int> the event kinds of this P&L, in statement order */
    abstract protected function kinds(): array;

    /**
     * @return array{
     *     filters: LedgerFilters,
     *     statement: list<array{kind: int, label: string, count: int, qty: BigDecimal, gross: BigDecimal, revenue: BigDecimal, cost: BigDecimal, carried: BigDecimal, realized: BigDecimal, uncovered: BigDecimal, uncovered_revenue: BigDecimal}>,
     *     totals: array<string, BigDecimal|int>,
     *     lines: list<array<string, mixed>>
     * }
     */
    public function summary(LedgerFilters $filters, bool $withLines = true): array
    {
        $rows = $filters->events(DB::table('tbl_ledger_event as e'))
            ->whereIn('e.event_kind', $this->kinds())
            ->where('e.status', Ledger::ACTIVE)
            ->groupBy('e.event_kind')
            ->selectRaw('e.event_kind, count(*) as c, sum(e.qty) as qty, sum(e.gross) as gross, sum(e.revenue) as revenue, sum(e.cost) as cost,'
                .' sum(e.carried) as carried, sum(e.realized) as realized, sum(e.uncovered_qty) as uncovered,'
                .' sum(case when e.uncovered_qty > 0 and e.qty <> 0 then e.revenue * e.uncovered_qty / e.qty else 0 end) as uncovered_revenue')
            ->get()
            ->keyBy('event_kind');

        $statement = [];
        $totals = [
            'count' => 0, 'qty' => Dec::zero(Dec::WEIGHT), 'gross' => Dec::zero(Dec::WEIGHT), 'revenue' => Dec::zero(), 'cost' => Dec::zero(),
            'carried' => Dec::zero(), 'realized' => Dec::zero(), 'uncovered' => Dec::zero(Dec::WEIGHT), 'uncovered_revenue' => Dec::zero(),
        ];

        foreach ($this->kinds() as $kind) {
            $r = $rows[$kind] ?? null;
            $row = [
                'kind' => $kind,
                'label' => EventKind::label($kind),
                'count' => (int) ($r->c ?? 0),
                'qty' => Dec::weight($r->qty ?? 0),
                'gross' => Dec::weight($r->gross ?? 0),
                'revenue' => Dec::amount($r->revenue ?? 0),
                'cost' => Dec::amount($r->cost ?? 0),
                'carried' => Dec::amount($r->carried ?? 0),
                'realized' => Dec::amount($r->realized ?? 0),
                'uncovered' => Dec::weight($r->uncovered ?? 0),
                'uncovered_revenue' => Dec::amount($r->uncovered_revenue ?? 0),
            ];
            $statement[] = $row;

            $totals['count'] += $row['count'];
            foreach (['qty', 'gross', 'revenue', 'cost', 'carried', 'realized', 'uncovered', 'uncovered_revenue'] as $key) {
                $totals[$key] = $totals[$key]->plus($row[$key]);
            }
        }

        return [
            'filters' => $filters,
            'statement' => $statement,
            'totals' => $totals,
            'lines' => $withLines ? $this->lines($filters) : [],
        ];
    }

    /** @return list<array<string, mixed>> one row per realised event of the period, newest first */
    public function lines(LedgerFilters $filters): array
    {
        $events = $filters->events(DB::table('tbl_ledger_event as e'))
            ->whereIn('e.event_kind', $this->kinds())
            ->where('e.status', Ledger::ACTIVE)
            ->leftJoin('tbl_item as i', 'i.id', '=', 'e.item_id')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'e.party')
            ->orderByDesc('e.event_date')->orderByDesc('e.id')
            ->select('e.*', 'i.item_code', 'i.karat', 'p.party_name')
            ->get();

        $lines = [];
        foreach ($events as $e) {
            $qty = Dec::weight($e->qty);
            $gross = Dec::weight($e->gross);
            $revenue = Dec::amount($e->revenue);

            $lines[] = [
                'id' => (int) $e->id,
                'date' => (string) $e->event_date,
                'kind' => (int) $e->event_kind,
                'kind_label' => EventKind::label((int) $e->event_kind),
                'source_type' => (string) $e->source_type,
                'source_id' => (int) $e->source_id,
                'reference' => SourceType::reference((string) $e->source_type, (int) $e->source_id),
                'party' => trim((string) ($e->party_name ?? '')),
                'item_id' => (int) $e->item_id,
                'item_code' => trim((string) ($e->item_code ?? '')),
                'karat' => trim((string) ($e->karat ?? '')),
                'barcode' => (string) $e->barcode,
                'branch' => (int) $e->branch,
                'gross' => $gross,
                'purity' => Dec::purity($e->purity),
                'qty' => $qty,
                'unit_price' => $e->unit_price === null ? null : Dec::rate($e->unit_price),
                'per_gross' => Dec::div($revenue, $gross),
                'revenue' => $revenue,
                'cost' => Dec::amount($e->cost),
                'carried' => Dec::amount($e->carried),
                'realized' => Dec::amount($e->realized),
                'uncovered' => Dec::weight($e->uncovered_qty),
                'flags' => array_values(array_filter(explode(',', (string) $e->flags))),
                'related_event_id' => (int) $e->related_event_id,
            ];
        }

        return $lines;
    }

    /**
     * The cost layers one event consumed — the FIFO trail of a sale.
     *
     * @return list<array{reference: string, layer_date: string, unit_cost: BigDecimal, qty: BigDecimal, cost: BigDecimal, basis: string, repointed: bool, barcode: string}>
     */
    public function allocations(int $eventId): array
    {
        return DB::table('tbl_ledger_allocation as a')
            ->join('tbl_ledger_layer as l', 'l.id', '=', 'a.layer_id')
            ->where('a.event_id', $eventId)
            ->where('a.status', Ledger::ACTIVE)
            ->orderBy('l.layer_date')->orderBy('l.sort_key')->orderBy('a.id')
            ->get(['a.qty', 'a.cost', 'a.kind', 'l.source_type', 'l.source_id', 'l.layer_date', 'l.unit_cost', 'l.cost_basis', 'l.barcode'])
            ->map(fn ($r) => [
                'reference' => SourceType::reference((string) $r->source_type, (int) $r->source_id),
                'source_type' => (string) $r->source_type,
                'source_id' => (int) $r->source_id,
                'layer_date' => (string) $r->layer_date,
                'unit_cost' => Dec::rate($r->unit_cost),
                'qty' => Dec::weight($r->qty),
                'cost' => Dec::amount($r->cost),
                'basis' => Ledger::BASIS_LABELS[(int) $r->cost_basis] ?? '',
                'repointed' => (int) $r->kind === Ledger::ALLOC_REPOINT,
                'barcode' => (string) $r->barcode,
            ])
            ->all();
    }
}
