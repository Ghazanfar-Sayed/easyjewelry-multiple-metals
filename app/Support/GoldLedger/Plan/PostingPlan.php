<?php

namespace App\Support\GoldLedger\Plan;

use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;

/**
 * What one document should have in the ledger right now — built by a mapper from the document's
 * current rows (App\Services\GoldLedger\Mapping) or by hand in a test, and applied by
 * App\Support\GoldLedger\LedgerPoster. An empty plan is a deleted document (or one with nothing
 * priced, no making and no obligation).
 *
 * The plan is pure data: its canonical() form is what the document's fingerprint is made of, so
 * a document whose plan has not changed is never reposted.
 */
final class PostingPlan
{
    /** @var list<LayerSpec> */
    public array $layers = [];

    /** @var list<ConsumeSpec> */
    public array $consumptions = [];

    /** @var list<RestoreSpec> */
    public array $restores = [];

    /** @var list<ObligationSpec> */
    public array $obligations = [];

    /** @var list<array{kind: string, message: string, qty?: string, amount?: string}> exceptions to record (informational) */
    public array $notes = [];

    /** @var list<array{0: string, 1: int}> documents whose posting this plan reads (a return reads its invoice) */
    public array $dependsOn = [];

    /**
     * @param  int|null  $rank  same-day replay rank (SourceType::rank()); null = from the type alone.
     *                          Part of every layer's sort key, so the FIFO order of same-day layers
     *                          does not depend on row ids (an edit re-inserts its lines).
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly string $date,
        public readonly int $branch = 0,
        public readonly int $party = 0,
        public readonly ?string $reference = null,
        public readonly ?int $rank = null,
    ) {}

    public function rank(): int
    {
        return $this->rank ?? SourceType::rank($this->sourceType);
    }

    public static function poolKey(int $kind, int $metal, int $itemId = 0, int $party = 0): array
    {
        return ['kind' => $kind, 'metal' => $metal, 'item_id' => $itemId, 'party' => $party];
    }

    public function reference(): string
    {
        return $this->reference ?? SourceType::reference($this->sourceType, $this->sourceId);
    }

    /** Nothing to post. A plan with only notes still gets a posting, so its exceptions can be superseded. */
    public function isEmpty(): bool
    {
        return $this->layers === [] && $this->consumptions === [] && $this->restores === [] && $this->obligations === [] && $this->notes === [];
    }

    public function note(string $kind, string $message, ?string $qty = null, ?string $amount = null): void
    {
        $this->notes[] = array_filter(['kind' => $kind, 'message' => $message, 'qty' => $qty, 'amount' => $amount], fn ($v) => $v !== null);
    }

    /** Every pool this plan touches (locked, in id order, before anything is written). */
    public function poolKeys(): array
    {
        $keys = [];
        foreach ([...$this->layers, ...$this->consumptions, ...$this->restores] as $spec) {
            $keys[] = $spec->poolKey();
        }
        foreach ($this->obligations as $obligation) {
            $keys[] = self::poolKey(Ledger::POOL_OBLIGATION, $obligation->metal, 0, $obligation->party);
        }

        return $keys;
    }

    public function canonical(): array
    {
        return [
            'doc' => [$this->sourceType, $this->sourceId, $this->date, $this->branch, $this->party],
            'layers' => array_map(fn (LayerSpec $s) => $s->canonical(), $this->layers),
            'consumptions' => array_map(fn (ConsumeSpec $s) => $s->canonical(), $this->consumptions),
            'restores' => array_map(fn (RestoreSpec $s) => $s->canonical(), $this->restores),
            'obligations' => array_map(fn (ObligationSpec $s) => $s->canonical(), $this->obligations),
            'notes' => $this->notes,
        ];
    }
}
