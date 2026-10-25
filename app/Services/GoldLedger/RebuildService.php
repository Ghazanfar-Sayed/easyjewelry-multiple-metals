<?php

namespace App\Services\GoldLedger;

use App\Services\GoldLedger\Mapping\MapperContext;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerPoster;
use App\Support\GoldLedger\SourceType;
use App\Support\GoldLedger\Store\LedgerStore;
use App\Support\GoldLedger\Store\MemoryLedgerStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * `ej:ledger-rebuild`: empties the ledger and replays every existing document in date order with
 * the same mappers and the same poster the perpetual posting uses — in soft mode, so history is
 * never refused: what would be refused today is recorded in tbl_ledger_exception instead, for the
 * user to correct and rebuild again before going live.
 *
 * Replay order: date, then the same-day rank of SourceType::rank() (inflows before outflows), then
 * id. A dry run posts into a MemoryLedgerStore and leaves the tables alone.
 */
final class RebuildService
{
    /** Tables emptied by a rebuild (not the rate history, the valuation snapshots or the runs). */
    public const TABLES = [
        'tbl_ledger_document', 'tbl_ledger_posting', 'tbl_ledger_pool', 'tbl_ledger_layer', 'tbl_ledger_allocation',
        'tbl_ledger_event', 'tbl_ledger_obligation', 'tbl_ledger_obligation_match', 'tbl_ledger_exception',
    ];

    /**
     * @param  callable(int $done, int $total): void|null  $progress
     * @return array{documents: int, exceptions: array<string, int>, run_id: int, dry_run: bool, items: array{classified: array<string, int>, unclassified: list<string>}}
     */
    public function run(bool $dryRun = false, int $chunk = 200, ?callable $progress = null, int $userId = 0): array
    {
        // items seeded / imported after the metal column was added have none: classify them first,
        // or their gold would be left out of every priced pool (a dry run only reports it)
        $classified = (new ItemClassifier)->classify(! $dryRun);

        $documents = $this->documents();
        $context = new MapperContext;
        $store = $dryRun ? new MemoryLedgerStore : new DbLedgerStore(lock: false);

        $runId = 0;
        if (! $dryRun) {
            foreach (self::TABLES as $table) {
                DB::table($table)->truncate();
            }

            $runId = (int) DB::table('tbl_ledger_run')->insertGetId([
                'kind' => Ledger::RUN_REBUILD, 'status' => Ledger::RUN_RUNNING, 'started_at' => now(), 'user_id' => $userId,
                'note' => count($documents).' documents',
            ]);
        }

        $poster = new LedgerPoster($store, false, Ledger::ORIGIN_REBUILD, $runId, $userId);
        $done = 0;

        try {
            foreach (array_chunk($documents, max(1, $chunk)) as $batch) {
                $post = function () use ($batch, $poster, $context, &$done, $progress, $documents) {
                    foreach ($batch as [$type, $id]) {
                        $poster->sync(GoldLedger::plan($type, $id, $context));
                        $done++;
                    }
                    if ($progress) {
                        $progress($done, count($documents));
                    }
                };

                $dryRun ? $post() : DB::transaction($post);
            }
        } catch (Throwable $e) {
            if ($runId > 0) {
                DB::table('tbl_ledger_run')->where('id', $runId)->update(['status' => Ledger::RUN_FAILED, 'finished_at' => now(), 'documents' => $done, 'note' => mb_substr($e->getMessage(), 0, 500)]);
            }

            throw $e;
        }

        $exceptions = $this->exceptionCounts($store);

        if ($runId > 0) {
            DB::table('tbl_ledger_run')->where('id', $runId)->update([
                'status' => Ledger::RUN_DONE, 'finished_at' => now(), 'documents' => $done, 'exceptions' => array_sum($exceptions),
            ]);
        }

        return ['documents' => $done, 'exceptions' => $exceptions, 'run_id' => $runId, 'dry_run' => $dryRun, 'items' => $classified];
    }

    /**
     * Every document the ledger posts, in replay order.
     *
     * @return list<array{0: string, 1: int}>
     */
    public function documents(): array
    {
        $queries = [
            DB::table('tbl_party')->where('metal_opening_balance', '!=', 0)
                ->selectRaw("'".SourceType::PARTY_OPENING."' as type, id, '1970-01-01' as date, ? as `rank`", [SourceType::rank(SourceType::PARTY_OPENING)]),
            $this->dated('tbl_opening', SourceType::OPENING),
            $this->dated('tbl_bill', SourceType::BILL),
            $this->dated('tbl_sales_return', SourceType::SALES_RETURN),
            DB::table('tbl_fix_metal')->where('invoice_id', 0)->where('bill_id', 0)
                ->selectRaw("'".SourceType::FIXING."' as type, id, coalesce(date, '1970-01-01') as date, case when type = 0 then ? else ? end as `rank`", [
                    SourceType::rank(SourceType::FIXING, true), SourceType::rank(SourceType::FIXING, false),
                ]),
            DB::table('tbl_transaction_metal_main')
                ->selectRaw("'".SourceType::VOUCHER."' as type, id, coalesce(date, '1970-01-01') as date, case when type = 2 and to_party = 0 then ? else ? end as `rank`", [
                    SourceType::rank(SourceType::VOUCHER, true), SourceType::rank(SourceType::VOUCHER, false),
                ]),
            $this->dated('tbl_exchange_metal', SourceType::EXCHANGE),
            $this->dated('tbl_invoice', SourceType::INVOICE),
            $this->dated('tbl_purchase_return', SourceType::PURCHASE_RETURN),
        ];

        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'd')->orderBy('date')->orderBy('rank')->orderBy('id')->get()
            ->map(fn ($row) => [(string) $row->type, (int) $row->id])
            ->all();
    }

    private function dated(string $table, string $type)
    {
        return DB::table($table)->selectRaw("'".$type."' as type, id, coalesce(date, '1970-01-01') as date, ? as `rank`", [SourceType::rank($type)]);
    }

    /** @return array<string, int> kind => active exceptions */
    private function exceptionCounts(LedgerStore $store): array
    {
        if ($store instanceof MemoryLedgerStore) {
            $counts = [];
            foreach ($store->exceptions as $row) {
                if ($row['status'] === Ledger::ACTIVE) {
                    $counts[$row['kind']] = ($counts[$row['kind']] ?? 0) + 1;
                }
            }

            return $counts;
        }

        if (! Schema::hasTable('tbl_ledger_exception')) {
            return [];
        }

        return DB::table('tbl_ledger_exception')->where('status', Ledger::ACTIVE)->groupBy('kind')->selectRaw('kind, count(*) as c')
            ->pluck('c', 'kind')->map(fn ($c) => (int) $c)->all();
    }
}
