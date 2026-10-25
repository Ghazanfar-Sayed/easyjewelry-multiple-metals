<?php

namespace App\Services\GoldLedger\Reports;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\SourceType;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Gold Obligations — the Unfix metal owed in pure grams, apart from priced inventory:
 * + a party owes the company metal (an Unfix sale not yet fixed or paid in metal),
 * − the company owes a party metal (an Unfix purchase not yet fixed or paid).
 *
 * Every movement is matched FIFO against the movements of the other sign that settled it (a
 * fixing, a metal voucher, a return — tbl_ledger_obligation_match), so the report shows not only
 * the balance but which documents are still open and since when.
 */
final class ObligationService
{
    /** @return array{rows: list<array<string, mixed>>, receivable: BigDecimal, payable: BigDecimal} */
    public function summary(LedgerFilters $filters): array
    {
        $balances = DB::table('tbl_ledger_obligation as o')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'o.party')
            ->where('o.status', Ledger::ACTIVE)->where('o.metal', $filters->metal)->where('o.ob_date', '<=', $filters->to)
            ->when($filters->branch !== null, fn ($q) => $q->where('p.branch', $filters->branch))
            ->groupBy('o.party', 'p.party_name')
            ->selectRaw('o.party, p.party_name, sum(o.qty) as qty, count(*) as movements, max(o.ob_date) as last_date')
            ->get();

        $open = $this->openMovements($filters->metal);

        $rows = [];
        $receivable = Dec::zero(Dec::WEIGHT);
        $payable = Dec::zero(Dec::WEIGHT);
        foreach ($balances as $b) {
            $balance = Dec::weight($b->qty);
            if ($balance->isZero()) {
                continue;
            }
            if ($balance->isPositive()) {
                $receivable = $receivable->plus($balance);
            } else {
                $payable = $payable->plus($balance->abs());
            }

            $partyOpen = $open[(int) $b->party] ?? [];
            $rows[] = [
                'party' => (int) $b->party,
                'name' => trim((string) ($b->party_name ?? '#'.$b->party)),
                'balance' => $balance,
                'direction' => $balance->isPositive() ? 'Owes the company' : 'The company owes',
                'movements' => (int) $b->movements,
                'open_documents' => count($partyOpen),
                'open_since' => $partyOpen === [] ? null : min(array_column($partyOpen, 'date')),
                'last_date' => (string) $b->last_date,
            ];
        }

        // largest balance first, then by name
        usort($rows, fn ($a, $b) => $b['balance']->abs()->compareTo($a['balance']->abs()) ?: strcmp($a['name'], $b['name']));

        return ['rows' => $rows, 'receivable' => $receivable, 'payable' => $payable];
    }

    /**
     * Every movement of one party up to $to (Y-m-d, null = all), with what is still open of it. The
     * open grams are those of today's matching: a settlement dated after $to is already counted.
     *
     * @return list<array<string, mixed>>
     */
    public function movements(int $party, int $metal, ?string $to = null): array
    {
        $rows = DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->where('party', $party)->where('metal', $metal)
            ->when($to !== null, fn ($q) => $q->where('ob_date', '<=', $to))
            ->orderBy('ob_date')->orderBy('sort_key')->orderBy('id')->get();

        $matched = $this->matchedTotals($party, $metal);

        return $rows->map(function ($o) use ($matched) {
            $qty = Dec::weight($o->qty);
            $used = $matched[(int) $o->id] ?? Dec::zero(Dec::WEIGHT);

            return [
                'id' => (int) $o->id,
                'date' => (string) $o->ob_date,
                'kind' => ObligationSpec::LABELS[$o->kind] ?? (string) $o->kind,
                'reference' => SourceType::reference((string) $o->source_type, (int) $o->source_id),
                'source_type' => (string) $o->source_type,
                'source_id' => (int) $o->source_id,
                'qty' => $qty,
                'settled' => $used,
                'open' => $qty->abs()->minus($used),
            ];
        })->all();
    }

    /** @return array<int, BigDecimal> obligation id => grams matched (as opener or settler) */
    private function matchedTotals(int $party, int $metal): array
    {
        $totals = [];
        foreach (DB::table('tbl_ledger_obligation_match')->where('party', $party)->where('metal', $metal)->get(['open_id', 'settle_id', 'qty']) as $m) {
            foreach ([(int) $m->open_id, (int) $m->settle_id] as $id) {
                $totals[$id] = ($totals[$id] ?? Dec::zero(Dec::WEIGHT))->plus(Dec::weight($m->qty));
            }
        }

        return $totals;
    }

    /** @return array<int, list<array{id: int, date: string}>> party => its movements with grams still open */
    private function openMovements(int $metal): array
    {
        $matched = [];
        foreach (DB::table('tbl_ledger_obligation_match')->where('metal', $metal)->get(['open_id', 'settle_id', 'qty']) as $m) {
            foreach ([(int) $m->open_id, (int) $m->settle_id] as $id) {
                $matched[$id] = ($matched[$id] ?? Dec::zero(Dec::WEIGHT))->plus(Dec::weight($m->qty));
            }
        }

        $open = [];
        foreach (DB::table('tbl_ledger_obligation')->where('status', Ledger::ACTIVE)->where('metal', $metal)->get(['id', 'party', 'qty', 'ob_date']) as $o) {
            $left = Dec::weight($o->qty)->abs()->minus($matched[(int) $o->id] ?? Dec::zero(Dec::WEIGHT));
            if ($left->isPositive()) {
                $open[(int) $o->party][] = ['id' => (int) $o->id, 'date' => (string) $o->ob_date];
            }
        }

        return $open;
    }
}
