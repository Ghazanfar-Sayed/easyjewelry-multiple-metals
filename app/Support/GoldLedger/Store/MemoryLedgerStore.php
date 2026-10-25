<?php

namespace App\Support\GoldLedger\Store;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use Brick\Math\BigDecimal;

/**
 * LedgerStore on PHP arrays — the unit tests of the poster run on it without a database, and
 * it behaves exactly like the tables (same ordering rules, same "active" filters). Locks are
 * no-ops: one PHP process has nothing to race with.
 */
final class MemoryLedgerStore implements LedgerStore
{
    public array $documents = [];

    public array $postings = [];

    public array $pools = [];

    public array $layers = [];

    public array $allocations = [];

    public array $events = [];

    public array $obligations = [];

    public array $matches = [];

    public array $exceptions = [];

    private int $sequence = 0;

    private function next(): int
    {
        return ++$this->sequence;
    }

    public function lockDocument(string $sourceType, int $sourceId, array $attributes = []): array
    {
        foreach ($this->documents as $id => $doc) {
            if ($doc['source_type'] === $sourceType && $doc['source_id'] === $sourceId) {
                return $doc;
            }
        }

        $id = $this->next();
        $this->documents[$id] = $attributes + [
            'id' => $id, 'source_type' => $sourceType, 'source_id' => $sourceId, 'doc_date' => null, 'branch' => 0, 'party' => 0,
            'reference' => '', 'current_posting_id' => null, 'fingerprint' => null, 'version' => 0,
        ];
        $this->documents[$id]['id'] = $id;

        return $this->documents[$id];
    }

    public function document(string $sourceType, int $sourceId): ?array
    {
        foreach ($this->documents as $doc) {
            if ($doc['source_type'] === $sourceType && $doc['source_id'] === $sourceId) {
                return $doc;
            }
        }

        return null;
    }

    public function updateDocument(int $id, array $changes): void
    {
        $this->documents[$id] = $changes + $this->documents[$id];
    }

    public function addPosting(array $row): int
    {
        $id = $this->next();
        $this->postings[$id] = ['id' => $id] + $row;

        return $id;
    }

    public function posting(int $id): ?array
    {
        return $this->postings[$id] ?? null;
    }

    public function lockPools(array $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            $name = self::poolName($key);
            foreach ($this->pools as $id => $pool) {
                if (self::poolName($pool) === $name) {
                    $ids[$name] = $id;
                    continue 2;
                }
            }
            $id = $this->next();
            $this->pools[$id] = ['id' => $id, 'kind' => $key['kind'], 'metal' => $key['metal'], 'ownership' => Ledger::OWNER_COMPANY, 'item_id' => $key['item_id'], 'party' => $key['party']];
            $ids[$name] = $id;
        }

        return $ids;
    }

    public static function poolName(array $key): string
    {
        return $key['kind'].':'.$key['metal'].':'.$key['item_id'].':'.$key['party'];
    }

    public function poolKeysOfPosting(int $postingId): array
    {
        $poolIds = [];
        foreach ([$this->layers, $this->allocations, $this->events, $this->obligations] as $rows) {
            foreach ($rows as $row) {
                if ($row['posting_id'] === $postingId) {
                    $poolIds[$row['pool_id']] = true;
                }
            }
        }

        return array_values(array_map(fn ($id) => array_intersect_key($this->pools[$id], array_flip(['kind', 'metal', 'item_id', 'party'])), array_keys($poolIds)));
    }

    public function addLayer(array $row): int
    {
        $id = $this->next();
        $this->layers[$id] = ['id' => $id] + $row;

        return $id;
    }

    public function updateLayer(int $id, array $changes): void
    {
        $this->layers[$id] = $changes + $this->layers[$id];
    }

    public function layer(int $id): ?array
    {
        return $this->layers[$id] ?? null;
    }

    public function openLayers(int $poolId, array $filter = []): array
    {
        $rows = array_filter($this->layers, fn ($l) => $l['pool_id'] === $poolId
            && $l['status'] === Ledger::ACTIVE
            && $l['remaining_qty']->isPositive()
            && $this->matchesFilter($l, $filter));

        usort($rows, fn ($a, $b) => [$a['layer_date'], $a['sort_key'], $a['id']] <=> [$b['layer_date'], $b['sort_key'], $b['id']]);

        return array_values($rows);
    }

    private function matchesFilter(array $layer, array $filter): bool
    {
        if (array_key_exists('barcode', $filter) && $layer['barcode'] !== $filter['barcode']) {
            return false;
        }
        if (isset($filter['source']) && ($layer['source_type'] !== $filter['source'][0] || $layer['source_id'] !== $filter['source'][1])) {
            return false;
        }
        if (($filter['on_or_before'] ?? null) !== null && $layer['layer_date'] > $filter['on_or_before']) {
            return false;
        }

        return true;
    }

    public function remainingAfter(int $poolId, string $date, array $filter = []): BigDecimal
    {
        $sum = Dec::zero(Dec::WEIGHT);
        foreach ($this->openLayers($poolId, ['on_or_before' => null] + $filter) as $layer) {
            if ($layer['layer_date'] > $date) {
                $sum = $sum->plus($layer['remaining_qty']);
            }
        }

        return $sum;
    }

    public function lastLayer(int $poolId, array $filter = []): ?array
    {
        $rows = array_filter($this->layers, fn ($l) => $l['pool_id'] === $poolId && $this->matchesFilter($l, $filter) && $l['qty']->isPositive());
        usort($rows, fn ($a, $b) => [$b['layer_date'], $b['sort_key'], $b['id']] <=> [$a['layer_date'], $a['sort_key'], $a['id']]);

        return $rows[0] ?? null;
    }

    public function layersOfPosting(int $postingId): array
    {
        return array_values(array_filter($this->layers, fn ($l) => $l['posting_id'] === $postingId && in_array($l['status'], [Ledger::ACTIVE, Ledger::ORPHANED], true)));
    }

    public function addAllocation(array $row): int
    {
        $id = $this->next();
        $this->allocations[$id] = ['id' => $id] + $row;

        return $id;
    }

    public function updateAllocation(int $id, array $changes): void
    {
        $this->allocations[$id] = $changes + $this->allocations[$id];
    }

    public function allocationsOfPosting(int $postingId): array
    {
        return array_values(array_filter($this->allocations, fn ($a) => $a['posting_id'] === $postingId && $a['status'] === Ledger::ACTIVE));
    }

    public function allocationsOnLayers(array $layerIds, int $exceptPostingId): array
    {
        $rows = array_filter($this->allocations, fn ($a) => in_array($a['layer_id'], $layerIds, true)
            && $a['posting_id'] !== $exceptPostingId && $a['status'] === Ledger::ACTIVE);
        usort($rows, fn ($a, $b) => [$a['alloc_date'], $a['id']] <=> [$b['alloc_date'], $b['id']]);

        return array_values($rows);
    }

    public function allocationsOfEvent(int $eventId): array
    {
        return array_values(array_filter($this->allocations, fn ($a) => $a['event_id'] === $eventId && $a['status'] === Ledger::ACTIVE));
    }

    public function restoredFrom(int $allocationId, int $exceptPostingId): BigDecimal
    {
        $sum = Dec::zero(Dec::WEIGHT);
        foreach ($this->layers as $layer) {
            if (($layer['origin_allocation_id'] ?? 0) === $allocationId && $layer['posting_id'] !== $exceptPostingId
                && in_array($layer['status'], [Ledger::ACTIVE, Ledger::ORPHANED], true)) {
                $sum = $sum->plus($layer['qty']);
            }
        }

        return $sum;
    }

    public function addEvent(array $row): int
    {
        $id = $this->next();
        $this->events[$id] = ['id' => $id] + $row;

        return $id;
    }

    public function updateEvent(int $id, array $changes): void
    {
        $this->events[$id] = $changes + $this->events[$id];
    }

    public function event(int $id): ?array
    {
        return $this->events[$id] ?? null;
    }

    public function eventsOfPosting(int $postingId): array
    {
        return array_values(array_filter($this->events, fn ($e) => $e['posting_id'] === $postingId && $e['status'] === Ledger::ACTIVE));
    }

    public function eventsOfDocument(string $sourceType, int $sourceId, array $kinds): array
    {
        $doc = $this->document($sourceType, $sourceId);
        if ($doc === null || ! $doc['current_posting_id']) {
            return [];
        }

        return array_values(array_filter($this->eventsOfPosting((int) $doc['current_posting_id']), fn ($e) => in_array($e['event_kind'], $kinds, true)));
    }

    public function addObligation(array $row): int
    {
        $id = $this->next();
        $this->obligations[$id] = ['id' => $id] + $row;

        return $id;
    }

    public function updateObligation(int $id, array $changes): void
    {
        $this->obligations[$id] = $changes + $this->obligations[$id];
    }

    public function obligationsOfPosting(int $postingId): array
    {
        return array_values(array_filter($this->obligations, fn ($o) => $o['posting_id'] === $postingId && $o['status'] === Ledger::ACTIVE));
    }

    public function activeObligations(int $party, int $metal): array
    {
        $rows = array_filter($this->obligations, fn ($o) => $o['party'] === $party && $o['metal'] === $metal && $o['status'] === Ledger::ACTIVE);
        usort($rows, fn ($a, $b) => [$a['ob_date'], $a['sort_key'], $a['id']] <=> [$b['ob_date'], $b['sort_key'], $b['id']]);

        return array_values($rows);
    }

    public function replaceMatches(int $party, int $metal, array $matches): void
    {
        $this->matches[$party.':'.$metal] = $matches;
    }

    public function addException(array $row): int
    {
        $id = $this->next();
        $this->exceptions[$id] = ['id' => $id, 'status' => Ledger::ACTIVE] + $row;

        return $id;
    }

    public function supersedeExceptions(int $postingId): void
    {
        foreach ($this->exceptions as $id => $row) {
            if (($row['posting_id'] ?? 0) === $postingId) {
                $this->exceptions[$id]['status'] = Ledger::REVERSED;
            }
        }
    }
}
