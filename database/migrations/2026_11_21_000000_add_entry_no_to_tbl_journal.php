<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * General journal lines: a journal ENTRY (date, branch, currency, rate, memo + N >= 2 debit / credit
 * lines) is stored as paired tbl_journal rows (App\Services\JournalEntryService::pair()), every row of
 * one entry carrying entry_no = the id of its first row. Every existing journal keeps entry_no NULL
 * and stays a one-row entry: the entry key is COALESCE(entry_no, id). Nothing that sums tbl_journal
 * changes — each row is still one from (credit) -> to (debit) movement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_journal', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_journal', 'entry_no')) {
                $table->integer('entry_no')->nullable()->default(null);
            }
        });

        if (! $this->hasIndex('tbl_journal', 'idx_journal_entry_no')) {
            Schema::table('tbl_journal', fn (Blueprint $table) => $table->index('entry_no', 'idx_journal_entry_no'));
        }
    }

    public function down(): void
    {
        if ($this->hasIndex('tbl_journal', 'idx_journal_entry_no')) {
            Schema::table('tbl_journal', fn (Blueprint $table) => $table->dropIndex('idx_journal_entry_no'));
        }

        Schema::table('tbl_journal', function (Blueprint $table) {
            if (Schema::hasColumn('tbl_journal', 'entry_no')) {
                $table->dropColumn('entry_no');
            }
        });
    }

    private function hasIndex(string $table, string $index): bool
    {
        return DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index]) !== [];
    }
};
