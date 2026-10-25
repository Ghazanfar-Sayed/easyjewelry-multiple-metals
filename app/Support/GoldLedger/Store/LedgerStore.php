<?php

namespace App\Support\GoldLedger\Store;

use Brick\Math\BigDecimal;

/**
 * Persistence of the gold ledger as App\Support\GoldLedger\LedgerPoster needs it.
 *
 * Rows are plain arrays keyed by the tbl_ledger_* column names; every quantity / amount / rate is
 * a Brick\Math\BigDecimal on the way in and out. Two implementations:
 *  - App\Services\GoldLedger\DbLedgerStore   the tables, SELECT … FOR UPDATE on documents, pools
 *                                            and layers (perpetual posting and the rebuild);
 *  - MemoryLedgerStore                       arrays, for the unit tests and dry runs.
 */
interface LedgerStore
{
    /** The head of a document, created when missing, locked until the transaction ends. */
    public function lockDocument(string $sourceType, int $sourceId, array $attributes = []): array;

    public function document(string $sourceType, int $sourceId): ?array;

    public function updateDocument(int $id, array $changes): void;

    public function addPosting(array $row): int;

    public function posting(int $id): ?array;

    /**
     * Creates the missing pools and locks all of them in ascending id order (deadlock-free).
     *
     * @param  list<array{kind: int, metal: int, item_id: int, party: int}>  $keys
     * @return array<string, int> "kind:metal:item:party" => pool id
     */
    public function lockPools(array $keys): array;

    /** @return list<array{kind: int, metal: int, item_id: int, party: int}> pools a posting wrote to */
    public function poolKeysOfPosting(int $postingId): array;

    public function addLayer(array $row): int;

    public function updateLayer(int $id, array $changes): void;

    public function layer(int $id): ?array;

    /**
     * Active layers with grams left, oldest first (layer_date, sort_key, id).
     *
     * @param  array{barcode?: string, source?: array{0: string, 1: int}, on_or_before?: string|null}  $filter
     *                                                                                                          barcode '' = weight stock only (no piece layers); null date = any date
     */
    public function openLayers(int $poolId, array $filter = []): array;

    /** Grams left in active layers of the pool dated after $date (for a refusal message). */
    public function remainingAfter(int $poolId, string $date, array $filter = []): BigDecimal;

    /** The most recent layer of the pool (any status), for the last-known making cost. */
    public function lastLayer(int $poolId, array $filter = []): ?array;

    /** @return list<array> layers a posting created (active or orphaned) */
    public function layersOfPosting(int $postingId): array;

    public function addAllocation(array $row): int;

    public function updateAllocation(int $id, array $changes): void;

    /** @return list<array> active allocations made by a posting (consumptions and repoints) */
    public function allocationsOfPosting(int $postingId): array;

    /** @return list<array> active allocations of OTHER postings on these layers, oldest first */
    public function allocationsOnLayers(array $layerIds, int $exceptPostingId): array;

    /** @return list<array> active allocations of an event */
    public function allocationsOfEvent(int $eventId): array;

    /** Grams of an allocation already put back by active layers of other postings. */
    public function restoredFrom(int $allocationId, int $exceptPostingId): BigDecimal;

    public function addEvent(array $row): int;

    public function updateEvent(int $id, array $changes): void;

    public function event(int $id): ?array;

    /** @return list<array> active events of a posting */
    public function eventsOfPosting(int $postingId): array;

    /** @return list<array> active events of the current posting of a document */
    public function eventsOfDocument(string $sourceType, int $sourceId, array $kinds): array;

    public function addObligation(array $row): int;

    public function updateObligation(int $id, array $changes): void;

    /** @return list<array> active obligations of a posting */
    public function obligationsOfPosting(int $postingId): array;

    /** @return list<array> active obligations of a party + metal, oldest first */
    public function activeObligations(int $party, int $metal): array;

    /** @param list<array{open_id: int, settle_id: int, qty: BigDecimal, match_date: string}> $matches */
    public function replaceMatches(int $party, int $metal, array $matches): void;

    public function addException(array $row): int;

    /** Marks the exceptions recorded by a posting as superseded (the posting was reversed). */
    public function supersedeExceptions(int $postingId): void;
}
