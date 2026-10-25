<?php

namespace Tests\Feature\GoldLedger;

use App\Services\GoldLedger\DbLedgerStore;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\PostingPlan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The row locks that keep two documents from consuming the same priced grams: while one sync
 * holds the gold pool (DbLedgerStore::lockPools, SELECT … FOR UPDATE), a second connection that
 * wants the same pool waits — here it gives up after one second (innodb_lock_wait_timeout), which
 * is what proves it was blocked. And the posting table's unique keys refuse a duplicate version.
 *
 * It needs two real connections, so it does not use the rolled-back fixture of the other ledger
 * tests (whose deletes would hold those locks themselves); the only row it may commit is the gold
 * pool's own row, which every ledger has anyway.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/LedgerConcurrencyTest.php
 */
class LedgerConcurrencyTest extends TestCase
{
    private const SECOND = 'mysql_ledger_concurrency';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.'.self::SECOND => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::connection(self::SECOND)->rollBack();
        DB::purge(self::SECOND);
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_a_second_sync_waits_for_the_pool_the_first_one_holds(): void
    {
        $key = PostingPlan::poolKey(Ledger::POOL_PRICED, ItemMetal::GOLD);

        // the pool row must exist for both connections
        (new DbLedgerStore)->lockPools([$key]);
        $poolId = (int) DB::table('tbl_ledger_pool')->where('kind', Ledger::POOL_PRICED)->where('metal', ItemMetal::GOLD)
            ->where('item_id', 0)->where('party', 0)->value('id');

        DB::beginTransaction();
        (new DbLedgerStore)->lockPools([$key]);

        $second = DB::connection(self::SECOND);
        $second->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $second->beginTransaction();

        try {
            $second->table('tbl_ledger_pool')->where('id', $poolId)->lockForUpdate()->get();
            $this->fail('the second connection should have waited for the pool lock');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0), 'lock wait timeout');
        }

        // once the first one commits (here: rolls back), the pool is free again
        DB::rollBack();
        $this->assertCount(1, $second->table('tbl_ledger_pool')->where('id', $poolId)->lockForUpdate()->get());
    }

    public function test_a_document_version_can_be_posted_and_reversed_only_once(): void
    {
        DB::beginTransaction();

        $document = (int) DB::table('tbl_ledger_document')->insertGetId(['source_type' => 'concurrency_test', 'source_id' => 1, 'version' => 1]);
        $row = ['document_id' => $document, 'version' => 1, 'kind' => Ledger::POST, 'created_at' => now()];
        $first = (int) DB::table('tbl_ledger_posting')->insertGetId($row);

        try {
            DB::table('tbl_ledger_posting')->insert($row);
            $this->fail('a second posting of the same version must be rejected');
        } catch (QueryException $e) {
            $this->assertSame(1062, (int) ($e->errorInfo[1] ?? 0), 'duplicate key');
        }

        DB::table('tbl_ledger_posting')->insert(['document_id' => $document, 'version' => 2, 'kind' => Ledger::REVERSE, 'reverses_posting_id' => $first, 'created_at' => now()]);

        $this->expectException(QueryException::class);
        DB::table('tbl_ledger_posting')->insert(['document_id' => $document, 'version' => 3, 'kind' => Ledger::REVERSE, 'reverses_posting_id' => $first, 'created_at' => now()]);
    }
}
