<?php

namespace App\Services\GoldLedger;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Store\LedgerStore;
use App\Support\GoldLedger\Store\MemoryLedgerStore;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * LedgerStore on the tbl_ledger_* tables.
 *
 * Concurrency: the document head, the pools and the layers a sync reads for consumption are read
 * with SELECT … FOR UPDATE inside the caller's transaction, pools in ascending id order, so two
 * documents taking gold from the same pool are serialised and can never consume the same grams;
 * two syncs of the same document are serialised on its head row and the second one is a no-op.
 * The unique keys of tbl_ledger_posting reject a duplicate version or a second reversal outright.
 *
 * Every DECIMAL column is read into a BigDecimal and written from one as a fixed-scale string.
 */
final class DbLedgerStore implements LedgerStore
{
    private const DECIMALS = [
        'tbl_ledger_layer' => ['gross' => Dec::WEIGHT, 'purity' => Dec::PURITY, 'qty' => Dec::WEIGHT, 'unit_cost' => Dec::RATE, 'cost' => Dec::AMOUNT, 'remaining_qty' => Dec::WEIGHT, 'remaining_cost' => Dec::AMOUNT],
        'tbl_ledger_allocation' => ['qty' => Dec::WEIGHT, 'cost' => Dec::AMOUNT],
        'tbl_ledger_event' => ['gross' => Dec::WEIGHT, 'purity' => Dec::PURITY, 'qty' => Dec::WEIGHT, 'revenue' => Dec::AMOUNT, 'cost' => Dec::AMOUNT, 'carried' => Dec::AMOUNT, 'realized' => Dec::AMOUNT, 'unit_price' => Dec::RATE, 'uncovered_qty' => Dec::WEIGHT],
        'tbl_ledger_obligation' => ['qty' => Dec::WEIGHT],
        'tbl_ledger_obligation_match' => ['qty' => Dec::WEIGHT],
        'tbl_ledger_exception' => ['qty' => Dec::WEIGHT, 'amount' => Dec::AMOUNT],
    ];

    private const INTS = [
        'id', 'pool_id', 'pool_kind', 'posting_id', 'source_id', 'line_id', 'item_id', 'barcode_id', 'branch', 'party', 'cost_basis',
        'origin_allocation_id', 'status', 'reversed_by_posting_id', 'layer_id', 'event_id', 'kind', 'repointed_to', 'event_kind',
        'metal', 'related_event_id', 'document_id', 'version', 'reverses_posting_id', 'origin', 'run_id', 'user_id', 'current_posting_id',
        'ownership',
    ];

    /** Tables whose `kind` is a code string rather than a number. */
    private const STRING_KIND = ['tbl_ledger_obligation', 'tbl_ledger_exception'];

    /** @param  bool  $lock  false during a rebuild: the run itself keeps every other writer out */
    public function __construct(private readonly bool $lock = true) {}

    private function forUpdate($query)
    {
        return $this->lock ? $query->lockForUpdate() : $query;
    }

    // ------------------------------------------------------------------ conversion

    private function read(string $table, ?object $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $out = (array) $row;
        foreach (self::DECIMALS[$table] ?? [] as $column => $scale) {
            if (array_key_exists($column, $out)) {
                $out[$column] = $out[$column] === null ? null : Dec::of($out[$column], $scale);
            }
        }
        foreach (self::INTS as $column) {
            if (isset($out[$column]) && ! ($column === 'kind' && in_array($table, self::STRING_KIND, true))) {
                $out[$column] = (int) $out[$column];
            }
        }

        return $out;
    }

    /** @return list<array> */
    private function readAll(string $table, iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->read($table, $row);
        }

        return $out;
    }

    private function write(string $table, array $row): array
    {
        foreach (self::DECIMALS[$table] ?? [] as $column => $scale) {
            if (array_key_exists($column, $row) && $row[$column] !== null) {
                $row[$column] = Dec::str($row[$column], $scale);
            }
        }

        return $row;
    }

    // ------------------------------------------------------------------ documents / postings

    public function lockDocument(string $sourceType, int $sourceId, array $attributes = []): array
    {
        DB::statement(
            'INSERT IGNORE INTO tbl_ledger_document (source_type, source_id, doc_date, branch, party, reference, version) VALUES (?, ?, ?, ?, ?, ?, 0)',
            [$sourceType, $sourceId, $attributes['doc_date'] ?? null, (int) ($attributes['branch'] ?? 0), (int) ($attributes['party'] ?? 0), (string) ($attributes['reference'] ?? '')]
        );

        $row = $this->forUpdate(DB::table('tbl_ledger_document')->where('source_type', $sourceType)->where('source_id', $sourceId))->first();

        return $this->read('tbl_ledger_document', $row);
    }

    public function document(string $sourceType, int $sourceId): ?array
    {
        return $this->read('tbl_ledger_document', DB::table('tbl_ledger_document')->where('source_type', $sourceType)->where('source_id', $sourceId)->first());
    }

    public function updateDocument(int $id, array $changes): void
    {
        DB::table('tbl_ledger_document')->where('id', $id)->update($changes);
    }

    public function addPosting(array $row): int
    {
        return (int) DB::table('tbl_ledger_posting')->insertGetId($row);
    }

    public function posting(int $id): ?array
    {
        return $this->read('tbl_ledger_posting', DB::table('tbl_ledger_posting')->where('id', $id)->first());
    }

    // ------------------------------------------------------------------ pools

    public function lockPools(array $keys): array
    {
        $unique = [];
        foreach ($keys as $key) {
            $unique[MemoryLedgerStore::poolName($key)] = $key;
        }
        if ($unique === []) {
            return [];
        }

        foreach ($unique as $key) {
            DB::statement(
                'INSERT IGNORE INTO tbl_ledger_pool (kind, metal, ownership, item_id, party) VALUES (?, ?, ?, ?, ?)',
                [(int) $key['kind'], (int) $key['metal'], Ledger::OWNER_COMPANY, (int) $key['item_id'], (int) $key['party']]
            );
        }

        $ids = DB::table('tbl_ledger_pool')
            ->where('ownership', Ledger::OWNER_COMPANY)
            ->where(function ($q) use ($unique) {
                foreach ($unique as $key) {
                    $q->orWhere(fn ($w) => $w->where('kind', $key['kind'])->where('metal', $key['metal'])->where('item_id', $key['item_id'])->where('party', $key['party']));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        // the lock itself, ascending id: every sync takes its pools in the same order
        $rows = $this->forUpdate(DB::table('tbl_ledger_pool')->whereIn('id', $ids)->orderBy('id'))->get();

        $out = [];
        foreach ($rows as $row) {
            $out[MemoryLedgerStore::poolName((array) $row)] = (int) $row->id;
        }

        return $out;
    }

    public function poolKeysOfPosting(int $postingId): array
    {
        $ids = DB::table('tbl_ledger_layer')->where('posting_id', $postingId)->distinct()->pluck('pool_id')
            ->merge(DB::table('tbl_ledger_allocation')->where('posting_id', $postingId)->distinct()->pluck('pool_id'))
            ->merge(DB::table('tbl_ledger_event')->where('posting_id', $postingId)->distinct()->pluck('pool_id'))
            ->merge(DB::table('tbl_ledger_obligation')->where('posting_id', $postingId)->distinct()->pluck('pool_id'))
            ->unique()->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('tbl_ledger_pool')->whereIn('id', $ids)->get(['kind', 'metal', 'item_id', 'party'])
            ->map(fn ($p) => ['kind' => (int) $p->kind, 'metal' => (int) $p->metal, 'item_id' => (int) $p->item_id, 'party' => (int) $p->party])
            ->all();
    }

    // ------------------------------------------------------------------ layers

    public function addLayer(array $row): int
    {
        return (int) DB::table('tbl_ledger_layer')->insertGetId($this->write('tbl_ledger_layer', $row));
    }

    public function updateLayer(int $id, array $changes): void
    {
        DB::table('tbl_ledger_layer')->where('id', $id)->update($this->write('tbl_ledger_layer', $changes));
    }

    public function layer(int $id): ?array
    {
        return $this->read('tbl_ledger_layer', DB::table('tbl_ledger_layer')->where('id', $id)->first());
    }

    private function layerFilter($query, array $filter)
    {
        if (array_key_exists('barcode', $filter)) {
            $query->where('barcode', $filter['barcode']);
        }
        if (isset($filter['source'])) {
            $query->where('source_type', $filter['source'][0])->where('source_id', $filter['source'][1]);
        }
        if (($filter['on_or_before'] ?? null) !== null) {
            $query->where('layer_date', '<=', $filter['on_or_before']);
        }

        return $query;
    }

    public function openLayers(int $poolId, array $filter = []): array
    {
        $query = $this->layerFilter(
            DB::table('tbl_ledger_layer')->where('pool_id', $poolId)->where('status', Ledger::ACTIVE)->where('remaining_qty', '>', 0),
            $filter
        )->orderBy('layer_date')->orderBy('sort_key')->orderBy('id');

        return $this->readAll('tbl_ledger_layer', $this->forUpdate($query)->get());
    }

    public function remainingAfter(int $poolId, string $date, array $filter = []): BigDecimal
    {
        $sum = $this->layerFilter(
            DB::table('tbl_ledger_layer')->where('pool_id', $poolId)->where('status', Ledger::ACTIVE)->where('layer_date', '>', $date),
            $filter
        )->sum('remaining_qty');

        return Dec::weight($sum);
    }

    public function lastLayer(int $poolId, array $filter = []): ?array
    {
        $row = $this->layerFilter(DB::table('tbl_ledger_layer')->where('pool_id', $poolId)->where('qty', '>', 0), $filter)
            ->orderByDesc('layer_date')->orderByDesc('sort_key')->orderByDesc('id')->first();

        return $this->read('tbl_ledger_layer', $row);
    }

    public function layersOfPosting(int $postingId): array
    {
        return $this->readAll('tbl_ledger_layer', DB::table('tbl_ledger_layer')->where('posting_id', $postingId)
            ->whereIn('status', [Ledger::ACTIVE, Ledger::ORPHANED])->orderBy('id')->get());
    }

    // ------------------------------------------------------------------ allocations

    public function addAllocation(array $row): int
    {
        return (int) DB::table('tbl_ledger_allocation')->insertGetId($this->write('tbl_ledger_allocation', $row));
    }

    public function updateAllocation(int $id, array $changes): void
    {
        DB::table('tbl_ledger_allocation')->where('id', $id)->update($this->write('tbl_ledger_allocation', $changes));
    }

    public function allocationsOfPosting(int $postingId): array
    {
        return $this->readAll('tbl_ledger_allocation', DB::table('tbl_ledger_allocation')->where('posting_id', $postingId)
            ->where('status', Ledger::ACTIVE)->orderBy('id')->get());
    }

    public function allocationsOnLayers(array $layerIds, int $exceptPostingId): array
    {
        if ($layerIds === []) {
            return [];
        }

        return $this->readAll('tbl_ledger_allocation', DB::table('tbl_ledger_allocation')->whereIn('layer_id', $layerIds)
            ->where('posting_id', '!=', $exceptPostingId)->where('status', Ledger::ACTIVE)
            ->orderBy('alloc_date')->orderBy('id')->get());
    }

    public function allocationsOfEvent(int $eventId): array
    {
        return $this->readAll('tbl_ledger_allocation', DB::table('tbl_ledger_allocation')->where('event_id', $eventId)
            ->where('status', Ledger::ACTIVE)->orderBy('id')->get());
    }

    public function restoredFrom(int $allocationId, int $exceptPostingId): BigDecimal
    {
        return Dec::weight(DB::table('tbl_ledger_layer')->where('origin_allocation_id', $allocationId)
            ->where('posting_id', '!=', $exceptPostingId)->whereIn('status', [Ledger::ACTIVE, Ledger::ORPHANED])->sum('qty'));
    }

    // ------------------------------------------------------------------ events

    public function addEvent(array $row): int
    {
        return (int) DB::table('tbl_ledger_event')->insertGetId($this->write('tbl_ledger_event', $row));
    }

    public function updateEvent(int $id, array $changes): void
    {
        DB::table('tbl_ledger_event')->where('id', $id)->update($this->write('tbl_ledger_event', $changes));
    }

    public function event(int $id): ?array
    {
        return $this->read('tbl_ledger_event', DB::table('tbl_ledger_event')->where('id', $id)->first());
    }

    public function eventsOfPosting(int $postingId): array
    {
        return $this->readAll('tbl_ledger_event', DB::table('tbl_ledger_event')->where('posting_id', $postingId)
            ->where('status', Ledger::ACTIVE)->orderBy('id')->get());
    }

    public function eventsOfDocument(string $sourceType, int $sourceId, array $kinds): array
    {
        $posting = DB::table('tbl_ledger_document')->where('source_type', $sourceType)->where('source_id', $sourceId)->value('current_posting_id');
        if (! $posting) {
            return [];
        }

        return $this->readAll('tbl_ledger_event', DB::table('tbl_ledger_event')->where('posting_id', $posting)
            ->where('status', Ledger::ACTIVE)->whereIn('event_kind', $kinds)->orderBy('id')->get());
    }

    // ------------------------------------------------------------------ obligations

    public function addObligation(array $row): int
    {
        return (int) DB::table('tbl_ledger_obligation')->insertGetId($this->write('tbl_ledger_obligation', $row));
    }

    public function updateObligation(int $id, array $changes): void
    {
        DB::table('tbl_ledger_obligation')->where('id', $id)->update($this->write('tbl_ledger_obligation', $changes));
    }

    public function obligationsOfPosting(int $postingId): array
    {
        return $this->readAll('tbl_ledger_obligation', DB::table('tbl_ledger_obligation')->where('posting_id', $postingId)
            ->where('status', Ledger::ACTIVE)->orderBy('id')->get());
    }

    public function activeObligations(int $party, int $metal): array
    {
        return $this->readAll('tbl_ledger_obligation', DB::table('tbl_ledger_obligation')->where('party', $party)->where('metal', $metal)
            ->where('status', Ledger::ACTIVE)->orderBy('ob_date')->orderBy('sort_key')->orderBy('id')->get());
    }

    public function replaceMatches(int $party, int $metal, array $matches): void
    {
        DB::table('tbl_ledger_obligation_match')->where('party', $party)->where('metal', $metal)->delete();

        foreach (array_chunk($matches, 500) as $chunk) {
            DB::table('tbl_ledger_obligation_match')->insert(array_map(fn ($m) => $this->write('tbl_ledger_obligation_match', [
                'party' => $party, 'metal' => $metal, 'open_id' => $m['open_id'], 'settle_id' => $m['settle_id'], 'qty' => $m['qty'], 'match_date' => $m['match_date'],
            ]), $chunk));
        }
    }

    // ------------------------------------------------------------------ exceptions

    public function addException(array $row): int
    {
        return (int) DB::table('tbl_ledger_exception')->insertGetId($this->write('tbl_ledger_exception', $row + ['status' => Ledger::ACTIVE]));
    }

    public function supersedeExceptions(int $postingId): void
    {
        DB::table('tbl_ledger_exception')->where('posting_id', $postingId)->where('status', Ledger::ACTIVE)->update(['status' => Ledger::REVERSED]);
    }
}
