<?php

namespace App\Support\GoldLedger;

use App\Support\GoldLedger\Plan\ConsumeSpec;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\Plan\RestoreSpec;
use App\Support\GoldLedger\Store\LedgerStore;
use Brick\Math\BigDecimal;

/**
 * Applies a document's PostingPlan to the ledger — the perpetual FIFO engine.
 *
 * sync() is idempotent: a plan with the fingerprint already stored on the document is a no-op.
 * Otherwise, in one go (inside the caller's transaction, every pool locked in id order first):
 *
 *  1. the document's current posting is REVERSED by a reversal posting: every allocation it made
 *     puts back exactly the grams and the cost it took, its events and obligations are reversed,
 *     and its layers are closed — remembering the allocations OTHER documents hold on them;
 *  2. the new version is POSTED: its layers, then those held allocations re-homed onto the new
 *     layers at their frozen cost (a re-priced layer posts a cost adjustment; grams that are no
 *     longer there are refused), then its consumptions (FIFO in pure grams for priced metal;
 *     piece-specific or FIFO in gross grams for making), the layers that carry an exchange's
 *     making, the sales-return restores and the obligations;
 *  3. the party obligations it touched are re-matched (ObligationNetting).
 *
 * Nothing posted is ever edited in place: rows only change status (and a layer its remaining
 * grams), each change naming the posting that made it.
 *
 * $enforce = true is the live ledger: a priced disposal short of priced grams, and an edit taking
 * back priced grams another document consumed, throw LedgerRefusedException. With false (the
 * rebuild, and the time before go-live) they are posted and recorded as exceptions instead.
 */
final class LedgerPoster
{
    private PostingPlan $plan;

    /** @var array<string, int> pool name => id, locked for this sync */
    private array $pools = [];

    private ?int $postingId = null;

    /** @var list<int> layers created by this posting (re-homing targets) */
    private array $newLayerIds = [];

    /** @var array<string, array{0: int, 1: int}> obligations to re-match: "party:metal" => [party, metal] */
    private array $parties = [];

    private string $today;

    public function __construct(
        private readonly LedgerStore $store,
        private readonly bool $enforce = true,
        private readonly int $origin = Ledger::ORIGIN_PERPETUAL,
        private readonly int $runId = 0,
        private readonly int $userId = 0,
        ?string $today = null,
    ) {
        $this->today = $today ?? date('Y-m-d');
    }

    public static function fingerprint(PostingPlan $plan, LedgerStore $store): string
    {
        $dependencies = [];
        foreach ($plan->dependsOn as [$type, $id]) {
            $dependencies[] = [$type, $id, $store->document($type, $id)['current_posting_id'] ?? null];
        }

        return hash('sha256', json_encode([$plan->canonical(), $dependencies], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** @return array{changed: bool, posting_id: int|null, document_id: int} */
    public function sync(PostingPlan $plan): array
    {
        $this->plan = $plan;
        $this->postingId = null;
        $this->newLayerIds = [];
        $this->parties = [];

        $head = $this->store->lockDocument($plan->sourceType, $plan->sourceId, [
            'doc_date' => $plan->date, 'branch' => $plan->branch, 'party' => $plan->party, 'reference' => $plan->reference(),
        ]);

        $fingerprint = self::fingerprint($plan, $this->store);
        $current = $head['current_posting_id'] ? (int) $head['current_posting_id'] : null;

        if ($head['fingerprint'] === $fingerprint) {
            return ['changed' => false, 'posting_id' => $current, 'document_id' => (int) $head['id']];
        }

        $keys = $plan->poolKeys();
        if ($current !== null) {
            array_push($keys, ...$this->store->poolKeysOfPosting($current));
        }
        $this->pools = $this->store->lockPools($keys);

        $version = (int) $head['version'];
        $held = [];
        $oldLayers = [];

        if ($current !== null || ! $plan->isEmpty()) {
            $version++;
        }

        if ($current !== null) {
            [$held, $oldLayers] = $this->reverse($current, $head, $version);
        }

        if (! $plan->isEmpty()) {
            $this->postingId = $this->store->addPosting([
                'document_id' => (int) $head['id'],
                'version' => $version,
                'kind' => Ledger::POST,
                'reverses_posting_id' => null,
                'fingerprint' => $fingerprint,
                'doc_date' => $plan->date,
                'origin' => $this->origin,
                'run_id' => $this->runId,
                'user_id' => $this->userId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // 1. layers with a cost of their own
        $carried = [];
        foreach ($plan->layers as $spec) {
            if ($spec->cost === null) {
                $carried[] = $spec;

                continue;
            }
            $this->addLayer($spec, $spec->cost, $spec->basis);
        }

        // 2. what other documents took out of the layers just replaced
        $this->rehome($held, $oldLayers);

        // 3. consumptions
        $carry = [];
        foreach ($plan->consumptions as $spec) {
            [$eventId, $cost] = $this->consume($spec);
            if ($spec->carryGroup !== null) {
                $carry[$spec->carryGroup][] = [$eventId, $cost];
            }
        }

        // 4. layers that inherit an exchange's making
        $this->addCarriedLayers($carried, $carry);

        // 5. sales returns
        foreach ($plan->restores as $spec) {
            $this->restore($spec);
        }

        // 6. obligations
        foreach ($plan->obligations as $spec) {
            $this->addObligation($spec);
        }

        foreach ($plan->notes as $note) {
            $this->exception($note['kind'], $note['message'], isset($note['qty']) ? Dec::weight($note['qty']) : null, isset($note['amount']) ? Dec::amount($note['amount']) : null);
        }

        foreach ($this->parties as [$party, $metal]) {
            $this->rematch($party, $metal);
        }

        $this->store->updateDocument((int) $head['id'], [
            'current_posting_id' => $this->postingId,
            'fingerprint' => $fingerprint,
            'version' => $version,
            'doc_date' => $plan->date,
            'branch' => $plan->branch,
            'party' => $plan->party,
            'reference' => $plan->reference(),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return ['changed' => true, 'posting_id' => $this->postingId, 'document_id' => (int) $head['id']];
    }

    // ------------------------------------------------------------------ reversal

    /** @return array{0: list<array>, 1: array<int, array>} [held allocations, the posting's layers by id] */
    private function reverse(int $current, array $head, int $version): array
    {
        $reversalId = $this->store->addPosting([
            'document_id' => (int) $head['id'],
            'version' => $version,
            'kind' => Ledger::REVERSE,
            'reverses_posting_id' => $current,
            'fingerprint' => $head['fingerprint'],
            'doc_date' => $head['doc_date'],
            'origin' => $this->origin,
            'run_id' => $this->runId,
            'user_id' => $this->userId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $reversed = ['status' => Ledger::REVERSED, 'reversed_by_posting_id' => $reversalId];

        // its own consumptions go back exactly where they came from
        foreach ($this->store->allocationsOfPosting($current) as $allocation) {
            $layer = $this->store->layer((int) $allocation['layer_id']);
            if ($layer !== null && $layer['status'] === Ledger::ACTIVE) {
                $this->store->updateLayer((int) $layer['id'], [
                    'remaining_qty' => $layer['remaining_qty']->plus($allocation['qty']),
                    'remaining_cost' => $layer['remaining_cost']->plus($allocation['cost']),
                ]);
            }
            $this->store->updateAllocation((int) $allocation['id'], $reversed);
        }

        foreach ($this->store->eventsOfPosting($current) as $event) {
            $this->store->updateEvent((int) $event['id'], $reversed);
        }

        foreach ($this->store->obligationsOfPosting($current) as $obligation) {
            $this->store->updateObligation((int) $obligation['id'], $reversed);
            $this->parties[$obligation['party'].':'.$obligation['metal']] = [(int) $obligation['party'], (int) $obligation['metal']];
        }

        $this->store->supersedeExceptions($current);

        $layers = [];
        foreach ($this->store->layersOfPosting($current) as $layer) {
            $layers[(int) $layer['id']] = $layer;
        }

        $held = $layers === [] ? [] : $this->store->allocationsOnLayers(array_keys($layers), $current);

        foreach ($layers as $id => $layer) {
            $this->store->updateLayer($id, $reversed + ['remaining_qty' => Dec::zero(Dec::WEIGHT), 'remaining_cost' => Dec::zero()]);
        }

        return [$held, $layers];
    }

    /**
     * Moves allocations of other documents off the layers just reversed onto the layers just
     * posted, oldest first, at their frozen cost. A target must be in the same pool, dated on or
     * before the consumption and — for a barcode piece — be the same piece.
     */
    private function rehome(array $held, array $oldLayers): void
    {
        foreach ($held as $allocation) {
            $old = $oldLayers[(int) $allocation['layer_id']];
            $need = $allocation['qty'];
            $targets = [];
            $available = Dec::zero(Dec::WEIGHT);

            foreach ($this->rehomeCandidates($old, $allocation) as $layer) {
                $take = Dec::min($need->minus($available), $layer['remaining_qty']);
                $targets[] = [$layer, $take];
                $available = $available->plus($take);
                if ($available->isEqualTo($need)) {
                    break;
                }
            }

            if ($available->isLessThan($need)) {
                $event = $this->store->event((int) $allocation['event_id']);
                $consumer = $event ? SourceType::reference((string) $event['source_type'], (int) $event['source_id']) : 'another document';

                if ($this->enforce && (int) $old['pool_kind'] === Ledger::POOL_PRICED) {
                    throw LedgerRefusedException::takesBack($this->plan->reference(), $consumer, $need->minus($available), (string) $allocation['alloc_date']);
                }

                // soft mode: the consumption stays where it is, on a layer kept as "orphaned"
                $this->store->updateLayer((int) $old['id'], ['status' => Ledger::ORPHANED]);
                $this->exception(ExceptionKind::ORPHANED, sprintf(
                    '%s was changed although %s g of it had been taken out by %s.',
                    $this->plan->reference(), Dec::str($need, 3), $consumer
                ), $need, null, (int) $allocation['event_id']);

                continue;
            }

            $newCost = Dec::zero();
            $allocated = Dec::zero();
            foreach ($targets as $i => [$layer, $take]) {
                $layerCost = $this->takeCost($layer, $take);
                $frozen = $i === array_key_last($targets)
                    ? $allocation['cost']->minus($allocated)
                    : Dec::share($allocation['cost'], $take, $need);
                $allocated = $allocated->plus($frozen);
                $newCost = $newCost->plus($layerCost);

                $this->store->updateLayer((int) $layer['id'], [
                    'remaining_qty' => $layer['remaining_qty']->minus($take),
                    'remaining_cost' => $layer['remaining_cost']->minus($layerCost),
                ]);

                $newId = $this->store->addAllocation([
                    'layer_id' => (int) $layer['id'],
                    'pool_id' => (int) $layer['pool_id'],
                    'event_id' => (int) $allocation['event_id'],
                    'posting_id' => (int) $allocation['posting_id'],
                    'alloc_date' => $allocation['alloc_date'],
                    'qty' => $take,
                    'cost' => $frozen,
                    'kind' => Ledger::ALLOC_REPOINT,
                    'status' => Ledger::ACTIVE,
                    'repointed_to' => null,
                    'reversed_by_posting_id' => null,
                ]);

                if ($i === 0) {
                    $this->store->updateAllocation((int) $allocation['id'], ['status' => Ledger::REPOINTED, 'repointed_to' => $newId]);
                }
            }

            $delta = $newCost->minus($allocation['cost']);
            if (! $delta->isZero()) {
                $layer = $targets[0][0];
                $this->addEvent([
                    'pool_id' => (int) $layer['pool_id'],
                    'event_kind' => (int) $old['pool_kind'] === Ledger::POOL_PRICED ? EventKind::GOLD_COST_ADJUSTMENT : EventKind::MAKING_VARIANCE,
                    'line_table' => (string) $layer['line_table'],
                    'line_id' => (int) $layer['line_id'],
                    'item_id' => (int) $layer['item_id'],
                    'barcode_id' => (int) $layer['barcode_id'],
                    'barcode' => (string) $layer['barcode'],
                    'branch' => (int) $layer['branch'],
                    'metal' => $this->poolMetal((int) $layer['pool_id']),
                    'event_date' => $this->origin === Ledger::ORIGIN_REBUILD ? $this->plan->date : $this->today,
                    'gross' => Dec::zero(Dec::WEIGHT),
                    'purity' => $layer['purity'],
                    'qty' => $need,
                    'revenue' => Dec::zero(),
                    'cost' => $delta,
                    'carried' => Dec::zero(),
                    'realized' => $delta->negated(),
                    'unit_price' => null,
                    'uncovered_qty' => Dec::zero(Dec::WEIGHT),
                    'related_event_id' => (int) $allocation['event_id'],
                    'flags' => '',
                ]);
            }
        }
    }

    /** @return list<array> fresh rows of this posting's layers that may take over $allocation */
    private function rehomeCandidates(array $old, array $allocation): array
    {
        $rows = [];
        foreach ($this->newLayerIds as $id) {
            $layer = $this->store->layer($id);
            if ($layer === null || $layer['status'] !== Ledger::ACTIVE || ! $layer['remaining_qty']->isPositive()
                || (int) $layer['pool_id'] !== (int) $old['pool_id'] || $layer['layer_date'] > $allocation['alloc_date']) {
                continue;
            }
            if ($old['barcode'] !== '' && $layer['barcode'] !== $old['barcode']) {
                continue;
            }
            $rows[] = $layer;
        }

        // the same line / item first, then FIFO order
        usort($rows, fn ($a, $b) => [
            (int) ($a['item_id'] !== $old['item_id']), $a['layer_date'], $a['sort_key'], $a['id'],
        ] <=> [
            (int) ($b['item_id'] !== $old['item_id']), $b['layer_date'], $b['sort_key'], $b['id'],
        ]);

        return $rows;
    }

    // ------------------------------------------------------------------ posting

    private function poolId(array $key): int
    {
        $name = $key['kind'].':'.$key['metal'].':'.$key['item_id'].':'.$key['party'];

        return $this->pools[$name] ??= $this->store->lockPools([$key])[$name];
    }

    private function poolMetal(int $poolId): int
    {
        foreach ($this->pools as $name => $id) {
            if ($id === $poolId) {
                return (int) explode(':', $name)[1];
            }
        }

        return 0;
    }

    private function sortKey(string $line): string
    {
        return sprintf('%02d-%012d-%s', $this->plan->rank(), $this->plan->sourceId, $line);
    }

    private function addLayer(LayerSpec|RestoreSpec $spec, BigDecimal $cost, int $basis, ?BigDecimal $qty = null, int $originAllocationId = 0): int
    {
        $qty ??= $spec->qty;
        $cost = Dec::amount($cost);
        $poolKey = $spec->poolKey();

        $id = $this->store->addLayer([
            'pool_id' => $this->poolId($poolKey),
            'pool_kind' => $poolKey['kind'],
            'posting_id' => $this->postingId,
            'source_type' => $this->plan->sourceType,
            'source_id' => $this->plan->sourceId,
            'line_table' => $spec->lineTable,
            'line_id' => $spec->lineId,
            'item_id' => $spec->itemId,
            'barcode_id' => $spec->barcodeId,
            'barcode' => $spec->barcode,
            'branch' => $spec->branch,
            'party' => $this->plan->party,
            'layer_date' => $this->plan->date,
            'sort_key' => $this->sortKey($spec->sortKey),
            'gross' => $qty->isEqualTo($spec->qty) ? $spec->gross : Dec::share($spec->gross, $qty, $spec->qty, Dec::WEIGHT),
            'purity' => $spec->purity,
            'qty' => $qty,
            'unit_cost' => Dec::div($cost, $qty) ?? Dec::zero(Dec::RATE),
            'cost' => $cost,
            'remaining_qty' => $qty,
            'remaining_cost' => $cost,
            'cost_basis' => $basis,
            'origin_allocation_id' => $originAllocationId,
            'status' => Ledger::ACTIVE,
            'reversed_by_posting_id' => null,
        ]);

        $this->newLayerIds[] = $id;

        return $id;
    }

    /** Cost of $take grams of a layer — its whole remaining cost when it is emptied, so nothing is left over. */
    private function takeCost(array $layer, BigDecimal $take): BigDecimal
    {
        return $take->isEqualTo($layer['remaining_qty'])
            ? $layer['remaining_cost']
            : Dec::mul($take, $layer['unit_cost']);
    }

    /** @return array{0: int, 1: BigDecimal} [event id, cost taken out] */
    private function consume(ConsumeSpec $spec): array
    {
        $poolKey = $spec->poolKey();
        $poolId = $this->poolId($poolKey);
        $priced = $poolKey['kind'] === Ledger::POOL_PRICED;

        $filter = match (true) {
            $spec->mode === ConsumeSpec::MODE_BARCODE => ['barcode' => $spec->barcode],
            $priced => ['on_or_before' => $this->plan->date],
            default => ['barcode' => '', 'on_or_before' => $this->plan->date],
        };

        $candidates = [];
        if ($spec->mode === ConsumeSpec::MODE_SOURCE) {
            foreach ($this->store->openLayers($poolId, ['source' => [$spec->sourceType, $spec->sourceId]] + $filter) as $layer) {
                $candidates[(int) $layer['id']] = $layer;
            }
        }
        foreach ($this->store->openLayers($poolId, $filter) as $layer) {
            $candidates[(int) $layer['id']] ??= $layer;
        }

        $onHand = Dec::zero(Dec::WEIGHT);
        foreach ($candidates as $layer) {
            $onHand = $onHand->plus($layer['remaining_qty']);
        }

        if ($priced && $spec->refusable && $this->enforce && $onHand->isLessThan($spec->qty)) {
            throw LedgerRefusedException::short(
                $this->plan->reference(),
                strtolower(ItemMetal::label($spec->metal)),
                $spec->qty,
                $onHand,
                $this->store->remainingAfter($poolId, $this->plan->date),
                $this->plan->date,
            );
        }

        // a barcode piece leaves whole: its layer goes with it even when the piece was re-weighed
        // (a revaluation) after it came in, so the piece's making is never "partly uncovered"
        $wholePiece = $spec->mode === ConsumeSpec::MODE_BARCODE;

        $left = $spec->qty;
        $cost = Dec::zero();
        $takes = [];
        foreach ($candidates as $layer) {
            if (! $left->isPositive() && ! $wholePiece) {
                break;
            }
            $take = $wholePiece ? $layer['remaining_qty'] : Dec::min($left, $layer['remaining_qty']);
            $takeCost = $this->takeCost($layer, $take);

            $this->store->updateLayer((int) $layer['id'], [
                'remaining_qty' => $layer['remaining_qty']->minus($take),
                'remaining_cost' => $layer['remaining_cost']->minus($takeCost),
            ]);

            $takes[] = [$layer, $take, $takeCost];
            $cost = $cost->plus($takeCost);
            $left = $left->minus($take);
        }

        if ($wholePiece && $takes !== []) {
            $left = Dec::zero(Dec::WEIGHT);
        }

        $covered = $spec->qty->minus($left);
        $uncovered = Dec::max($left, Dec::zero(Dec::WEIGHT));
        $flags = [];

        if ($uncovered->isPositive()) {
            if ($priced) {
                $flags[] = 'uncovered';
            } else {
                // making is never refused: the grams no layer covers cost the item's last making
                $last = $this->store->lastLayer($poolId, $spec->mode === ConsumeSpec::MODE_BARCODE ? [] : ['barcode' => '']);
                $unit = $last['unit_cost'] ?? Dec::zero(Dec::RATE);
                $cost = $cost->plus(Dec::mul($uncovered, $unit));
                $flags[] = 'deemed';
            }
        }

        $revenue = Dec::amount($spec->revenue);
        $earned = $priced && ! $covered->isEqualTo($spec->qty) ? Dec::share($revenue, $covered, $spec->qty) : $revenue;

        $eventId = $this->addEvent([
            'pool_id' => $poolId,
            'event_kind' => $spec->eventKind,
            'line_table' => $spec->lineTable,
            'line_id' => $spec->lineId,
            'item_id' => $spec->itemId,
            'barcode_id' => $spec->barcodeId,
            'barcode' => $spec->barcode,
            'branch' => $spec->branch,
            'metal' => $spec->metal,
            'event_date' => $this->plan->date,
            'gross' => $spec->gross,
            'purity' => $spec->purity,
            'qty' => $spec->qty,
            'revenue' => $revenue,
            'cost' => $cost,
            'carried' => Dec::zero(),
            'realized' => $earned->minus($cost),
            'unit_price' => Dec::div($revenue, $spec->qty),
            'uncovered_qty' => $uncovered,
            'related_event_id' => 0,
            'flags' => implode(',', $flags),
        ]);

        foreach ($takes as [$layer, $take, $takeCost]) {
            $this->store->addAllocation([
                'layer_id' => (int) $layer['id'],
                'pool_id' => $poolId,
                'event_id' => $eventId,
                'posting_id' => $this->postingId,
                'alloc_date' => $this->plan->date,
                'qty' => $take,
                'cost' => $takeCost,
                'kind' => Ledger::ALLOC_CONSUME,
                'status' => Ledger::ACTIVE,
                'repointed_to' => null,
                'reversed_by_posting_id' => null,
            ]);
        }

        if ($uncovered->isPositive()) {
            $this->exception(
                $priced ? ExceptionKind::UNCOVERED_GOLD : ExceptionKind::UNCOVERED_MAKING,
                $priced
                    ? sprintf('%s took out %s g of priced %s while only %s g was priced.', $this->plan->reference(), Dec::str($spec->qty, 3), strtolower(ItemMetal::label($spec->metal)), Dec::str($covered, 3))
                    : sprintf('%s: %s g of making had no making layer and was costed at the item\'s last making cost.', $this->plan->reference(), Dec::str($uncovered, 3)),
                $uncovered,
                null,
                $eventId,
            );
        }

        return [$eventId, $cost];
    }

    /** @param array<string, list<array{0: int, 1: BigDecimal}>> $carry */
    private function addCarriedLayers(array $carried, array $carry): void
    {
        $groups = [];
        foreach ($carried as $spec) {
            $groups[$spec->carryGroup ?? ''][] = $spec;
        }

        foreach ($groups as $group => $specs) {
            $events = $carry[$group] ?? [];
            $total = Dec::zero();
            foreach ($events as [, $cost]) {
                $total = $total->plus($cost);
            }

            if ($events === []) {
                foreach ($specs as $spec) {
                    $this->addLayer($spec, $spec->fallbackCost ?? Dec::zero(), $spec->fallbackCost === null ? Ledger::BASIS_ZERO : $spec->fallbackBasis);
                }

                continue;
            }

            $gross = Dec::zero(Dec::WEIGHT);
            foreach ($specs as $spec) {
                $gross = $gross->plus($spec->gross);
            }

            $given = Dec::zero();
            foreach ($specs as $i => $spec) {
                $share = $i === array_key_last($specs) ? $total->minus($given) : Dec::share($total, $spec->gross, $gross);
                $given = $given->plus($share);
                $this->addLayer($spec, $share, Ledger::BASIS_CARRIED);
            }
        }

        // what an exchange took out and did not carry into new pieces is a making loss
        foreach ($carry as $group => $events) {
            $hasTargets = isset($groups[$group]);
            foreach ($events as [$eventId, $cost]) {
                $carriedCost = $hasTargets ? $cost : Dec::zero();
                $this->store->updateEvent($eventId, ['carried' => $carriedCost, 'realized' => $carriedCost->minus($cost)]);
            }
        }
    }

    private function restore(RestoreSpec $spec): void
    {
        $events = $this->store->eventsOfDocument($spec->originalType, $spec->originalId, [$spec->restoreKind]);
        $sameItem = array_values(array_filter($events, fn ($e) => (int) $e['item_id'] === $spec->itemId));
        if ($sameItem !== [] || $spec->poolKind === Ledger::POOL_MAKING) {
            $events = $sameItem;
        }

        // what each allocation of the sale can still give back
        $sources = [];
        $total = Dec::zero(Dec::WEIGHT);
        foreach ($events as $event) {
            foreach ($this->store->allocationsOfEvent((int) $event['id']) as $allocation) {
                $available = $allocation['qty']->minus($this->store->restoredFrom((int) $allocation['id'], 0));
                if ($available->isPositive()) {
                    $sources[] = [$allocation, $available];
                    $total = $total->plus($available);
                }
            }
        }

        $restoreQty = Dec::min($spec->qty, $total);
        $restoredCost = Dec::zero();
        $given = Dec::zero(Dec::WEIGHT);

        if ($restoreQty->isPositive()) {
            foreach ($sources as $i => [$allocation, $available]) {
                $part = $i === array_key_last($sources)
                    ? $restoreQty->minus($given)
                    : Dec::share($restoreQty, $available, $total, Dec::WEIGHT);
                if (! $part->isPositive()) {
                    continue;
                }
                $given = $given->plus($part);
                $cost = Dec::share($allocation['cost'], $part, $allocation['qty']);
                $restoredCost = $restoredCost->plus($cost);
                $this->addLayer($spec, $cost, Ledger::BASIS_RESTORED, $part, (int) $allocation['id']);
            }
        }

        $unlinked = $spec->qty->minus($restoreQty);
        $unlinkedCost = Dec::zero();
        if ($unlinked->isPositive()) {
            $unlinkedCost = Dec::share(Dec::amount($spec->refund), $unlinked, $spec->qty);
            $this->addLayer($spec, $unlinkedCost, Ledger::BASIS_RETURN_PRICE, $unlinked);
        }

        $revenue = Dec::amount($spec->refund)->negated();
        $cost = $restoredCost->plus($unlinkedCost)->negated();

        $eventId = $this->addEvent([
            'pool_id' => $this->poolId($spec->poolKey()),
            'event_kind' => $spec->eventKind,
            'line_table' => $spec->lineTable,
            'line_id' => $spec->lineId,
            'item_id' => $spec->itemId,
            'barcode_id' => $spec->barcodeId,
            'barcode' => $spec->barcode,
            'branch' => $spec->branch,
            'metal' => $spec->metal,
            'event_date' => $this->plan->date,
            'gross' => $spec->gross->negated(),
            'purity' => $spec->purity,
            'qty' => $spec->qty->negated(),
            'revenue' => $revenue,
            'cost' => $cost,
            'carried' => Dec::zero(),
            'realized' => $revenue->minus($cost),
            'unit_price' => Dec::div(Dec::amount($spec->refund), $spec->qty),
            'uncovered_qty' => Dec::zero(Dec::WEIGHT),
            'related_event_id' => (int) ($events[0]['id'] ?? 0),
            'flags' => $unlinked->isPositive() ? 'unlinked' : '',
        ]);

        if ($unlinked->isPositive()) {
            $this->exception(ExceptionKind::UNLINKED_RETURN, sprintf(
                '%s: %s g could not be traced to %s and re-entered at the refunded price.',
                $this->plan->reference(), Dec::str($unlinked, 3), SourceType::reference($spec->originalType, $spec->originalId)
            ), $unlinked, $unlinkedCost, $eventId);
        }
    }

    private function addObligation(ObligationSpec $spec): void
    {
        $this->store->addObligation([
            'posting_id' => $this->postingId,
            'pool_id' => $this->poolId(PostingPlan::poolKey(Ledger::POOL_OBLIGATION, $spec->metal, 0, $spec->party)),
            'party' => $spec->party,
            'metal' => $spec->metal,
            'source_type' => $this->plan->sourceType,
            'source_id' => $this->plan->sourceId,
            'line_table' => $spec->lineTable,
            'line_id' => $spec->lineId,
            'branch' => $spec->branch,
            'ob_date' => $this->plan->date,
            'sort_key' => $this->sortKey($spec->sortKey),
            'qty' => $spec->qty,
            'kind' => $spec->kind,
            'status' => Ledger::ACTIVE,
            'reversed_by_posting_id' => null,
        ]);

        $this->parties[$spec->party.':'.$spec->metal] = [$spec->party, $spec->metal];
    }

    private function rematch(int $party, int $metal): void
    {
        $rows = array_map(fn ($o) => ['id' => (int) $o['id'], 'qty' => $o['qty'], 'ob_date' => $o['ob_date']], $this->store->activeObligations($party, $metal));

        $this->store->replaceMatches($party, $metal, ObligationNetting::match($rows)['matches']);
    }

    private function addEvent(array $row): int
    {
        return $this->store->addEvent($row + [
            'posting_id' => $this->postingId,
            'source_type' => $this->plan->sourceType,
            'source_id' => $this->plan->sourceId,
            'party' => $this->plan->party,
            'status' => Ledger::ACTIVE,
            'reversed_by_posting_id' => null,
        ]);
    }

    private function exception(string $kind, string $message, ?BigDecimal $qty = null, ?BigDecimal $amount = null, int $eventId = 0): void
    {
        $this->store->addException([
            'run_id' => $this->runId,
            'posting_id' => $this->postingId ?? 0,
            'event_id' => $eventId,
            'source_type' => $this->plan->sourceType,
            'source_id' => $this->plan->sourceId,
            'kind' => $kind,
            'qty' => $qty,
            'amount' => $amount,
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
