<?php

use App\Models\Account;
use App\Models\Party;
use App\Support\BalanceCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every opening goes into Shareholders (client request, 2026-11-09): the party, account and metal
 * openings saved without a "From" take their branch's default shareholder, so the shareholder takes
 * the other side of them as of the openings that name one (Party::openingsFrom(), the Trial Balance:
 * no longer Opening Balance Equity). A partner party's own opening is already Shareholders and a
 * Shareholders account has none, so both stay as they are. From now on the forms always ask for a From.
 *
 * What was filled in is kept in tbl_opening_from_backfill, so down() can put it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tbl_opening_from_backfill', function (Blueprint $table) {
            $table->id();
            $table->string('source', 10); // party | account | metal
            $table->unsignedInteger('row_id');
            $table->unsignedInteger('shareholder');
            $table->timestamp('created_at')->useCurrent();
        });

        Party::ensureShareholders();

        $partners = DB::table('tbl_party_type')->where('is_partner', 1)->pluck('id')->all();
        $shareholders = DB::table('tbl_party')->where('is_system', 1)->pluck('id', 'branch');

        foreach ($shareholders as $branch => $shareholder) {
            $this->fill('party', $shareholder, DB::table('tbl_party')
                ->where('branch', $branch)
                ->where('opening_from_party', 0)
                ->when($partners, fn ($q) => $q->whereNotIn('type', $partners))
                ->where(fn ($q) => $q->where('currency_opening_balance', '<>', 0)->orWhere('metal_opening_balance', '<>', 0)),
                'opening_from_party');

            $this->fill('account', $shareholder, DB::table('tbl_account')
                ->where('branch', $branch)
                ->where('opening_from_party', 0)
                ->where('type', '<>', Account::SHAREHOLDERS)
                ->where('currency_opening_balance', '<>', 0),
                'opening_from_party');

            $this->fill('metal', $shareholder, DB::table('tbl_opening')
                ->where('branch', $branch)
                ->where(fn ($q) => $q->where('from_party', 0)->orWhereNull('from_party')),
                'from_party');
        }

        BalanceCache::flush();
    }

    private function fill(string $source, int|string $shareholder, $query, string $column): void
    {
        $ids = $query->pluck('id')->all();

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('tbl_opening_from_backfill')->insert(array_map(
                fn ($id) => ['source' => $source, 'row_id' => (int) $id, 'shareholder' => (int) $shareholder],
                $chunk
            ));
            DB::table(['party' => 'tbl_party', 'account' => 'tbl_account', 'metal' => 'tbl_opening'][$source])
                ->whereIn('id', $chunk)
                ->update([$column => (int) $shareholder]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_opening_from_backfill')) {
            return;
        }

        foreach (['party' => ['tbl_party', 'opening_from_party'], 'account' => ['tbl_account', 'opening_from_party'], 'metal' => ['tbl_opening', 'from_party']] as $source => [$table, $column]) {
            DB::table('tbl_opening_from_backfill')->where('source', $source)->orderBy('id')
                ->chunk(500, function ($rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        // only where the From is still the one filled in
                        DB::table($table)->where('id', $row->row_id)->where($column, $row->shareholder)->update([$column => 0]);
                    }
                });
        }

        Schema::drop('tbl_opening_from_backfill');
        BalanceCache::flush();
    }
};
