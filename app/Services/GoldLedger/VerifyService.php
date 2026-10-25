<?php

namespace App\Services\GoldLedger;

use App\Services\GoldLedger\Mapping\MapperContext;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerPoster;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * `ej:ledger-verify` and the Ledger Reconciliation report: does the ledger still describe the
 * documents, and does it add up?
 *
 *  1. stale documents — the plan of a document as it is now no longer has the fingerprint the
 *     ledger stored for it (a writer path without the GoldLedger::sync() hook, a failed sync, a
 *     sync skipped during a rebuild). `--repair` reposts them;
 *  2. layer integrity — every active layer: grams in = grams allocated + grams left;
 *  3. metal reconciliation per metal — physical stock (barcodes in stock + weight stock) against
 *     priced grams left − priced grams sold uncovered − net Unfix obligations + the weight the
 *     exchanges and the revaluations added; the remainder is unexplained;
 *  4. making — every barcode piece in stock has a making layer;
 *  5. party balances — the ledger's obligations against fetchpartbals()' unfix balance (that one
 *     also counts hedge positions, tbl_position, which the ledger leaves out).
 */
final class VerifyService
{
    public function verify(bool $repair = false, bool $parties = true): array
    {
        return [
            'stale' => $this->staleDocuments($repair),
            'layers' => $this->brokenLayers(),
            'metals' => $this->metalReconciliation(),
            'pieces' => $this->piecesWithoutMaking(),
            'parties' => $parties ? $this->partyDifferences() : [],
        ];
    }

    public static function ok(array $report): bool
    {
        return $report['stale'] === [] && $report['layers'] === [] && $report['pieces'] === [];
    }

    /** @return list<array{type: string, id: int, reference: string, repaired: bool}> */
    public function staleDocuments(bool $repair = false): array
    {
        $context = new MapperContext;
        $store = new DbLedgerStore(lock: false);

        $documents = [];
        foreach ((new RebuildService)->documents() as [$type, $id]) {
            $documents[$type.':'.$id] = [$type, $id];
        }
        foreach (DB::table('tbl_ledger_document')->whereNotNull('current_posting_id')->get(['source_type', 'source_id']) as $head) {
            $documents[$head->source_type.':'.$head->source_id] ??= [(string) $head->source_type, (int) $head->source_id];
        }

        $stale = [];
        foreach ($documents as [$type, $id]) {
            $plan = GoldLedger::plan($type, $id, $context);
            $head = $store->document($type, $id);

            if ($head === null ? $plan->isEmpty() : $head['fingerprint'] === LedgerPoster::fingerprint($plan, $store)) {
                continue;
            }

            $repaired = false;
            if ($repair) {
                DB::transaction(fn () => GoldLedger::apply($type, $id, new DbLedgerStore, $context, false));
                $repaired = true;
            }

            $stale[] = ['type' => $type, 'id' => $id, 'reference' => SourceType::reference($type, $id), 'repaired' => $repaired];
        }

        return $stale;
    }

    /** @return list<array{layer_id: int, qty: string, used: string, remaining: string}> */
    public function brokenLayers(): array
    {
        return DB::table('tbl_ledger_layer as l')
            ->leftJoin('tbl_ledger_allocation as a', fn ($j) => $j->on('a.layer_id', '=', 'l.id')->where('a.status', Ledger::ACTIVE))
            ->where('l.status', Ledger::ACTIVE)
            ->groupBy('l.id', 'l.qty', 'l.remaining_qty')
            ->havingRaw('abs(l.qty - coalesce(sum(a.qty), 0) - l.remaining_qty) > 0.0000005')
            ->selectRaw('l.id as layer_id, l.qty, coalesce(sum(a.qty), 0) as used, l.remaining_qty as remaining')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /** @return list<array<string, mixed>> one row per metal */
    public function metalReconciliation(): array
    {
        $rows = [];

        $physical = [];
        foreach (DB::table('tbl_item_barcode as b')->join('tbl_item as i', 'i.id', '=', 'b.item_id')->where('b.available', 0)
            ->groupBy('i.metal')->selectRaw('i.metal, sum(b.pweight) as pure')->get() as $r) {
            $physical[(int) $r->metal] = Dec::weight($r->pure);
        }
        foreach (DB::table('tbl_item_nonbarcode as n')->join('tbl_item as i', 'i.id', '=', 'n.item_id')
            ->groupBy('i.metal')->selectRaw('i.metal, sum(n.rem_pweight) as pure')->get() as $r) {
            $physical[(int) $r->metal] = ($physical[(int) $r->metal] ?? Dec::zero(Dec::WEIGHT))->plus(Dec::weight($r->pure));
        }

        $priced = DB::table('tbl_ledger_layer as l')->join('tbl_ledger_pool as p', 'p.id', '=', 'l.pool_id')
            ->where('p.kind', Ledger::POOL_PRICED)->where('l.status', Ledger::ACTIVE)
            ->groupBy('p.metal')->selectRaw('p.metal, sum(l.remaining_qty) as qty')->pluck('qty', 'metal');

        $uncovered = DB::table('tbl_ledger_event')->whereIn('event_kind', EventKind::GOLD)->where('status', Ledger::ACTIVE)
            ->groupBy('metal')->selectRaw('metal, sum(uncovered_qty) as qty')->pluck('qty', 'metal');

        $obligations = DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->where('kind', '!=', 'opening')
            ->groupBy('metal')->selectRaw('metal, sum(qty) as qty')->pluck('qty', 'metal');

        $openings = DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->where('kind', 'opening')
            ->groupBy('metal')->selectRaw('metal, sum(qty) as qty')->pluck('qty', 'metal');

        $exchange = DB::table('tbl_exchange_metal_details as d')->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->groupBy('i.metal')->selectRaw('i.metal, sum(case when d.type = 2 then d.pweight when d.type = 1 then -d.pweight else 0 end) as qty')
            ->pluck('qty', 'metal');

        $revaluation = DB::table('tbl_metal_revaluation_details as d')->join('tbl_metal_revaluation as h', 'h.id', '=', 'd.revaluation_id')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')->where('h.status', 2)
            ->groupBy('i.metal')->selectRaw('i.metal, sum(d.new_pweight - d.old_pweight) as qty')->pluck('qty', 'metal');

        foreach (array_unique([...array_keys($physical), ...ItemMetal::PRICED]) as $metal) {
            $row = [
                'metal' => ItemMetal::label((int) $metal),
                'physical' => $physical[$metal] ?? Dec::zero(Dec::WEIGHT),
                'priced' => Dec::weight($priced[$metal] ?? 0),
                'uncovered' => Dec::weight($uncovered[$metal] ?? 0),
                'obligations' => Dec::weight($obligations[$metal] ?? 0),
                'party_openings' => Dec::weight($openings[$metal] ?? 0),
                'exchanges' => Dec::weight($exchange[$metal] ?? 0),
                'revaluations' => Dec::weight($revaluation[$metal] ?? 0),
            ];

            $expected = $row['priced']->minus($row['uncovered'])->minus($row['obligations'])->plus($row['exchanges'])->plus($row['revaluations']);
            $row['expected'] = $expected;
            $row['unexplained'] = $row['physical']->minus($expected);

            if (! $row['physical']->isZero() || ! $row['priced']->isZero() || ! $row['obligations']->isZero()) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return list<array{barcode_id: int, barcode: string, item_id: int}> */
    public function piecesWithoutMaking(): array
    {
        return DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_ledger_layer as l', fn ($j) => $j->on('l.barcode', '=', 'b.barcode')
                ->where('l.pool_kind', Ledger::POOL_MAKING)->where('l.status', Ledger::ACTIVE)->where('l.remaining_qty', '>', 0))
            ->where('b.available', 0)
            ->whereNull('l.id')
            ->select('b.id as barcode_id', 'b.barcode', 'b.item_id')
            ->limit(500)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /** @return list<array{party: int, name: string, ledger: BigDecimal, balance: BigDecimal, difference: BigDecimal}> */
    public function partyDifferences(): array
    {
        $ledger = DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->groupBy('party')
            ->selectRaw('party, sum(qty) as qty')->pluck('qty', 'party');

        $ids = DB::table('tbl_party')->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $rows = [];
        foreach (fetchpartbals($ids) as $party => $balance) {
            $own = Dec::weight($ledger[$party] ?? 0);
            $theirs = Dec::weight($balance[1] ?? 0);
            $difference = $theirs->minus($own);
            if ($difference->abs()->isGreaterThan('0.0005')) {
                $rows[] = ['party' => (int) $party, 'name' => (string) ($balance[0] ?? ''), 'ledger' => $own, 'balance' => $theirs, 'difference' => $difference];
            }
        }

        return $rows;
    }
}
