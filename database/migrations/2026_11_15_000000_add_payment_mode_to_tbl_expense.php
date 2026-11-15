<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enter Cheque: "Buy and Pay" (1, paid now from the bank in expense_account) or "Credit Party"
 * (2, owed to the party: no bank, the party is credited) — App\Support\ChequePayment. On the
 * cheque and on each of its lines, as the lines carry the header's bank and party too. Every
 * existing cheque is Buy and Pay, so nothing it posted changes.
 *
 * fetchpartbals() now sums the lines by party, so tbl_expense.party gets an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tbl_expense_main', 'tbl_expense'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'payment_mode')) {
                    $table->tinyInteger('payment_mode')->default(1);
                }
            });
        }

        if (! $this->hasIndex('tbl_expense', 'idx_expense_party')) {
            Schema::table('tbl_expense', fn (Blueprint $table) => $table->index('party', 'idx_expense_party'));
        }
    }

    public function down(): void
    {
        if ($this->hasIndex('tbl_expense', 'idx_expense_party')) {
            Schema::table('tbl_expense', fn (Blueprint $table) => $table->dropIndex('idx_expense_party'));
        }

        foreach (['tbl_expense_main', 'tbl_expense'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (Schema::hasColumn($name, 'payment_mode')) {
                    $table->dropColumn('payment_mode');
                }
            });
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        return DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index]) !== [];
    }
};
