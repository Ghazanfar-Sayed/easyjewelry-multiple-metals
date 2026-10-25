<?php

namespace App\Services\GoldLedger\Reports;

use App\Filament\Support\BillMath;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Gold Inventory Valuation — the UNREALIZED side, kept apart from every realized figure:
 *
 *   market value      = priced pure grams still on hand × the current pure gold rate
 *   historical cost   = what those grams cost (the FIFO layers they sit in, at their own rates)
 *   unrealized        = market value − historical cost
 *
 * Nothing here is posted: the layers keep their original costs, so the gain is never booked and
 * never counted again when the gold is later sold (that sale realises its own FIFO result). A
 * snapshot only stores the figures of a moment (tbl_ledger_valuation_snapshot), it touches no
 * layer. The making still in stock is valued separately, at its recorded cost.
 *
 * The current rate is the pure-gram value of the navbar's 22K rate (fetchgoldrate(), the same
 * conversion as App\Support\Fifo\MarketRate), unless the user types another one.
 */
final class InventoryValuationService
{
    /** Base-currency value of one pure gram of gold right now. */
    public static function currentGoldRate(): BigDecimal
    {
        return Dec::rate(BillMath::metalValue(1, fetchgoldrate(), 1, false));
    }

    public function rate(LedgerFilters $filters, mixed $override = null): BigDecimal
    {
        if ($override !== null && $override !== '' && is_numeric($override) && (float) $override > 0) {
            return Dec::rate($override);
        }

        return $filters->metal === ItemMetal::GOLD ? self::currentGoldRate() : Dec::zero(Dec::RATE);
    }

    /** @return array<string, mixed> */
    public function summary(LedgerFilters $filters, mixed $rateOverride = null): array
    {
        $rate = $this->rate($filters, $rateOverride);
        $layers = $this->layers($filters, $rate);

        $totals = ['qty' => Dec::zero(Dec::WEIGHT), 'cost' => Dec::zero(), 'market' => Dec::zero(), 'unrealized' => Dec::zero()];
        foreach ($layers as $layer) {
            foreach ($totals as $key => $value) {
                $totals[$key] = $value->plus($layer[$key]);
            }
        }
        $totals['average'] = Dec::div($totals['cost'], $totals['qty']);

        return [
            'filters' => $filters,
            'metal' => ItemMetal::label($filters->metal),
            'rate' => $rate,
            'rate_is_override' => $rateOverride !== null && $rateOverride !== '' && is_numeric($rateOverride) && (float) $rateOverride > 0,
            'layers' => $layers,
            'totals' => $totals,
            'rate_missing' => $rate->isZero(),
            'physical' => $this->physical($filters),
            'making' => $this->making($filters),
            'obligations' => $this->obligations($filters),
            'snapshots' => $this->snapshots($filters->metal),
        ];
    }

    /** @return list<array<string, mixed>> the priced layers still on hand, oldest first */
    private function layers(LedgerFilters $filters, BigDecimal $rate): array
    {
        $query = DB::table('tbl_ledger_layer as l')
            ->join('tbl_ledger_pool as p', 'p.id', '=', 'l.pool_id')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'l.item_id')
            ->where('p.kind', Ledger::POOL_PRICED)->where('p.metal', $filters->metal)
            ->where('l.status', Ledger::ACTIVE)->where('l.remaining_qty', '>', 0)
            ->when($filters->itemId > 0, fn ($q) => $q->where('l.item_id', $filters->itemId))
            ->when($filters->karat !== '', fn ($q) => $q->where('i.karat', $filters->karat))
            ->orderBy('l.layer_date')->orderBy('l.sort_key')->orderBy('l.id')
            ->select('l.*', 'i.item_code', 'i.karat');

        $rows = [];
        foreach ($query->get() as $l) {
            $qty = Dec::weight($l->remaining_qty);
            $cost = Dec::amount($l->remaining_cost);
            $market = Dec::mul($qty, $rate);

            $rows[] = [
                'id' => (int) $l->id,
                'reference' => SourceType::reference((string) $l->source_type, (int) $l->source_id),
                'source_type' => (string) $l->source_type,
                'source_id' => (int) $l->source_id,
                'date' => (string) $l->layer_date,
                'item_code' => trim((string) ($l->item_code ?? '')),
                'karat' => trim((string) ($l->karat ?? '')),
                'basis' => Ledger::BASIS_LABELS[(int) $l->cost_basis] ?? '',
                'deemed' => (int) $l->cost_basis === Ledger::BASIS_BOOK_RATE,
                'unit_cost' => Dec::rate($l->unit_cost),
                'qty' => $qty,
                'cost' => $cost,
                'market' => $market,
                'unrealized' => $market->minus($cost),
            ];
        }

        return $rows;
    }

    /** @return array{pieces: int, gross: BigDecimal, pure: BigDecimal} the physical stock of the metal */
    private function physical(LedgerFilters $filters): array
    {
        $barcodes = DB::table('tbl_item_barcode as b')->join('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)->where('i.metal', $filters->metal)
            ->when($filters->branch !== null, fn ($q) => $q->where('b.branch', $filters->branch))
            ->when($filters->itemId > 0, fn ($q) => $q->where('b.item_id', $filters->itemId))
            ->when($filters->karat !== '', fn ($q) => $q->where('i.karat', $filters->karat))
            ->when($filters->barcode !== '', fn ($q) => $q->where('b.barcode', 'like', '%'.$filters->barcode.'%'))
            ->selectRaw('count(*) as pieces, coalesce(sum(b.gweight), 0) as gross, coalesce(sum(b.pweight), 0) as pure')->first();

        $weight = DB::table('tbl_item_nonbarcode as n')->join('tbl_item as i', 'i.id', '=', 'n.item_id')
            ->where('i.metal', $filters->metal)
            ->when($filters->branch !== null, fn ($q) => $q->where('n.branch', $filters->branch))
            ->when($filters->itemId > 0, fn ($q) => $q->where('n.item_id', $filters->itemId))
            ->when($filters->karat !== '', fn ($q) => $q->where('i.karat', $filters->karat))
            ->selectRaw('coalesce(sum(n.rem_gweight), 0) as gross, coalesce(sum(n.rem_pweight), 0) as pure')->first();

        $includeWeight = $filters->barcode === '';

        return [
            'pieces' => (int) $barcodes->pieces,
            'gross' => Dec::weight($barcodes->gross)->plus($includeWeight ? Dec::weight($weight->gross) : Dec::zero(Dec::WEIGHT)),
            'pure' => Dec::weight($barcodes->pure)->plus($includeWeight ? Dec::weight($weight->pure) : Dec::zero(Dec::WEIGHT)),
        ];
    }

    /** @return array{gross: BigDecimal, cost: BigDecimal, items: list<array<string, mixed>>} making still in stock, at its recorded cost */
    private function making(LedgerFilters $filters): array
    {
        $rows = DB::table('tbl_ledger_layer as l')
            ->join('tbl_ledger_pool as p', 'p.id', '=', 'l.pool_id')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'l.item_id')
            ->where('p.kind', Ledger::POOL_MAKING)->where('p.metal', $filters->metal)
            ->where('l.status', Ledger::ACTIVE)->where('l.remaining_qty', '>', 0)
            ->when($filters->itemId > 0, fn ($q) => $q->where('l.item_id', $filters->itemId))
            ->when($filters->karat !== '', fn ($q) => $q->where('i.karat', $filters->karat))
            ->when($filters->barcode !== '', fn ($q) => $q->where('l.barcode', 'like', '%'.$filters->barcode.'%'))
            ->groupBy('l.item_id', 'i.item_code', 'i.karat')
            ->selectRaw('l.item_id, i.item_code, i.karat, count(*) as layers, sum(l.remaining_qty) as gross, sum(l.remaining_cost) as cost')
            ->orderBy('i.item_code')
            ->get();

        $gross = Dec::zero(Dec::WEIGHT);
        $cost = Dec::zero();
        $items = [];
        foreach ($rows as $r) {
            $g = Dec::weight($r->gross);
            $c = Dec::amount($r->cost);
            $gross = $gross->plus($g);
            $cost = $cost->plus($c);
            $items[] = ['item_id' => (int) $r->item_id, 'item_code' => trim((string) ($r->item_code ?? '')), 'karat' => trim((string) ($r->karat ?? '')), 'layers' => (int) $r->layers, 'gross' => $g, 'cost' => $c, 'per_gram' => Dec::div($c, $g)];
        }

        return ['gross' => $gross, 'cost' => $cost, 'items' => $items];
    }

    /** @return array{receivable: BigDecimal, payable: BigDecimal} Unfix metal owed to / by the company (memo, not inventory) */
    private function obligations(LedgerFilters $filters): array
    {
        $balances = DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->where('metal', $filters->metal)
            ->groupBy('party')->selectRaw('party, sum(qty) as qty')->pluck('qty');

        $receivable = Dec::zero(Dec::WEIGHT);
        $payable = Dec::zero(Dec::WEIGHT);
        foreach ($balances as $qty) {
            $qty = Dec::weight($qty);
            if ($qty->isPositive()) {
                $receivable = $receivable->plus($qty);
            } else {
                $payable = $payable->plus($qty->abs());
            }
        }

        return ['receivable' => $receivable, 'payable' => $payable];
    }

    /** @return list<object> the latest stored snapshots of one metal */
    public function snapshots(int $metal = ItemMetal::GOLD, int $limit = 12): array
    {
        return DB::table('tbl_ledger_valuation_snapshot')->where('metal', $metal)
            ->orderByDesc('as_of')->orderByDesc('id')->limit($limit)->get()->all();
    }

    /**
     * Stores the valuation of this moment for one metal (immutable; touches no layer). Refused
     * without a rate: a snapshot at 0 would store the whole cost as an unrealized loss.
     */
    public function snapshot(LedgerFilters $filters, mixed $rateOverride, string $note, int $userId): int
    {
        $summary = $this->summary(LedgerFilters::from(['metal' => $filters->metal]), $rateOverride);

        if ($summary['rate_missing']) {
            throw new \InvalidArgumentException('There is no current rate for '.strtolower($summary['metal']).': type the pure rate to value it at.');
        }

        return DB::transaction(function () use ($summary, $filters, $note, $userId) {
            $id = (int) DB::table('tbl_ledger_valuation_snapshot')->insertGetId([
                'as_of' => date('Y-m-d'),
                'taken_at' => now(),
                'metal' => $filters->metal,
                'gold_rate' => Dec::str($summary['rate'], Dec::RATE),
                'priced_qty' => Dec::str($summary['totals']['qty'], Dec::WEIGHT),
                'fifo_cost' => Dec::str($summary['totals']['cost']),
                'market_value' => Dec::str($summary['totals']['market']),
                'unrealized' => Dec::str($summary['totals']['unrealized']),
                'making_value' => Dec::str($summary['making']['cost']),
                'receivable' => Dec::str($summary['obligations']['receivable'], Dec::WEIGHT),
                'payable' => Dec::str($summary['obligations']['payable'], Dec::WEIGHT),
                'user_id' => $userId,
                'note' => mb_substr($note, 0, 500),
            ]);

            $lines = [[
                'snapshot_id' => $id, 'kind' => 'priced', 'metal' => $filters->metal, 'item_id' => 0,
                'qty' => Dec::str($summary['totals']['qty'], Dec::WEIGHT), 'cost' => Dec::str($summary['totals']['cost']),
                'rate' => Dec::str($summary['rate'], Dec::RATE), 'market_value' => Dec::str($summary['totals']['market']),
                'unrealized' => Dec::str($summary['totals']['unrealized']),
            ]];
            foreach ($summary['making']['items'] as $item) {
                $lines[] = [
                    'snapshot_id' => $id, 'kind' => 'making', 'metal' => $filters->metal, 'item_id' => $item['item_id'],
                    'qty' => Dec::str($item['gross'], Dec::WEIGHT), 'cost' => Dec::str($item['cost']), 'rate' => '0',
                    'market_value' => Dec::str($item['cost']), 'unrealized' => '0',
                ];
            }
            foreach (array_chunk($lines, 500) as $chunk) {
                DB::table('tbl_ledger_valuation_line')->insert($chunk);
            }

            return $id;
        });
    }
}
