<?php

namespace App\Services\GoldLedger;

use App\Services\GoldLedger\Mapping\BillMapper;
use App\Services\GoldLedger\Mapping\ExchangeMapper;
use App\Services\GoldLedger\Mapping\FixingMapper;
use App\Services\GoldLedger\Mapping\InvoiceMapper;
use App\Services\GoldLedger\Mapping\Mapper;
use App\Services\GoldLedger\Mapping\MapperContext;
use App\Services\GoldLedger\Mapping\OpeningMapper;
use App\Services\GoldLedger\Mapping\PartyOpeningMapper;
use App\Services\GoldLedger\Mapping\PurchaseReturnMapper;
use App\Services\GoldLedger\Mapping\SalesReturnMapper;
use App\Services\GoldLedger\Mapping\VoucherMapper;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerPoster;
use App\Support\GoldLedger\LedgerRefusedException;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use App\Support\GoldLedger\Store\LedgerStore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The one call every document writer makes — Classic controllers, Filament savers, both delete
 * paths — as the last statement inside its own transaction, after its rows are written:
 *
 *     GoldLedger::sync(SourceType::INVOICE, $id);
 *
 * It maps the document as it is now (deleted = nothing) and lets LedgerPoster reverse what the
 * ledger held for it and post the new version; a document that did not change is a no-op. A
 * hedge fixing is posted through its invoice / bill, and a sales return is reposted after the
 * invoice it returns.
 *
 * Once the ledger is live (`ej:ledger-golive`), a document the ledger refuses throws
 * LedgerRefusedException and the writer's transaction rolls back — nothing is saved. Before that,
 * and for any other failure, the document is saved: the ledger part is rolled back to its
 * savepoint and recorded as an exception for `ej:ledger-verify --repair`, so a ledger bug can
 * never stop the shop from invoicing.
 */
final class GoldLedger
{
    private static ?bool $installed = null;

    private static ?bool $enforcing = null;

    public static function mapper(string $type, MapperContext $context): Mapper
    {
        return match ($type) {
            SourceType::INVOICE => new InvoiceMapper($context),
            SourceType::BILL => new BillMapper($context),
            SourceType::SALES_RETURN => new SalesReturnMapper($context),
            SourceType::PURCHASE_RETURN => new PurchaseReturnMapper($context),
            SourceType::OPENING => new OpeningMapper($context),
            SourceType::EXCHANGE => new ExchangeMapper($context),
            SourceType::VOUCHER => new VoucherMapper($context),
            SourceType::FIXING => new FixingMapper($context),
            SourceType::PARTY_OPENING => new PartyOpeningMapper($context),
        };
    }

    public static function plan(string $type, int $id, ?MapperContext $context = null): PostingPlan
    {
        return self::mapper($type, $context ?? new MapperContext)->plan($id);
    }

    /** The ledger tables exist (the migration ran). */
    public static function installed(): bool
    {
        return self::$installed ??= Schema::hasTable('tbl_ledger_document') && Schema::hasTable('tbl_ledger_run');
    }

    /** The ledger is live: refusals are enforced (a go-live run exists). */
    public static function enforcing(): bool
    {
        return self::$enforcing ??= self::installed()
            && DB::table('tbl_ledger_run')->where('kind', Ledger::RUN_GOLIVE)->where('status', Ledger::RUN_DONE)->exists();
    }

    /** A rebuild is replaying every document right now. */
    public static function rebuilding(): bool
    {
        return self::installed()
            && DB::table('tbl_ledger_run')->where('kind', Ledger::RUN_REBUILD)->where('status', Ledger::RUN_RUNNING)->exists();
    }

    /** Forget the cached flags (after go-live / in tests). */
    public static function flush(): void
    {
        self::$installed = null;
        self::$enforcing = null;
    }

    /**
     * Post the current state of a document. Call it inside the writer's transaction, after the
     * document's rows (including a delete) are written.
     *
     * @throws LedgerRefusedException only while the ledger is live
     */
    public static function sync(string $type, int $id): void
    {
        if ($id <= 0 || ! SourceType::exists($type) || ! self::installed() || self::rebuilding()) {
            return;
        }

        if ($type === SourceType::FIXING && ($owner = FixingMapper::owner($id)) !== null) {
            [$type, $id] = $owner;
        }

        try {
            DB::transaction(fn () => self::apply($type, $id, new DbLedgerStore));
        } catch (LedgerRefusedException $e) {
            throw $e;
        } catch (Throwable $e) {
            if (self::isConcurrencyError($e)) {
                throw $e;
            }

            report($e);
            self::recordFailure($type, $id, $e);
        }
    }

    /** Posts a document and the documents that read its posting (a sales return reads its invoice). */
    public static function apply(string $type, int $id, LedgerStore $store, ?MapperContext $context = null, ?bool $enforce = null, int $depth = 0): void
    {
        $context ??= new MapperContext;
        $poster = new LedgerPoster($store, $enforce ?? self::enforcing(), Ledger::ORIGIN_PERPETUAL, 0, self::userId());
        $poster->sync(self::plan($type, $id, $context));

        if ($depth < 3) {
            foreach (self::dependents($type, $id) as [$dependentType, $dependentId]) {
                self::apply($dependentType, $dependentId, $store, $context, $enforce, $depth + 1);
            }
        }
    }

    /** @return list<array{0: string, 1: int}> */
    public static function dependents(string $type, int $id): array
    {
        if ($type !== SourceType::INVOICE || ! Schema::hasColumn('tbl_sales_return', 'original_invoice_id')) {
            return [];
        }

        return DB::table('tbl_sales_return')->where('original_invoice_id', $id)->orderBy('id')->pluck('id')
            ->map(fn ($returnId) => [SourceType::SALES_RETURN, (int) $returnId])->all();
    }

    private static function userId(): int
    {
        try {
            return (int) (auth()->id() ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private static function isConcurrencyError(Throwable $e): bool
    {
        return $e instanceof QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true);
    }

    private static function recordFailure(string $type, int $id, Throwable $e): void
    {
        try {
            DB::table('tbl_ledger_exception')->insert([
                'source_type' => $type,
                'source_id' => $id,
                'kind' => ExceptionKind::SYNC_FAILED,
                'message' => mb_substr(SourceType::reference($type, $id).': '.$e->getMessage(), 0, 1000),
                'status' => Ledger::ACTIVE,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // never let the record of a failure become a failure of its own
        }
    }
}
