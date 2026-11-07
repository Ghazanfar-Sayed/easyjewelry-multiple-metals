<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A "From" on party and account openings, like the one on a metal opening (tbl_opening.from_party):
 * opening_from_party is the shareholder who takes the other side of the opening
 * (App\Models\Party::openingsFrom()). 0 is an opening with no shareholder named, whose other side
 * stays on Opening Balance Equity, as it always did.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tbl_party', 'tbl_account'] as $table) {
            if (! Schema::hasColumn($table, 'opening_from_party')) {
                DB::statement("ALTER TABLE `{$table}` ADD COLUMN `opening_from_party` int NOT NULL DEFAULT 0, ADD KEY `idx_opening_from_party` (`opening_from_party`)");
            }
        }
    }

    public function down(): void
    {
        foreach (['tbl_party', 'tbl_account'] as $table) {
            if (Schema::hasColumn($table, 'opening_from_party')) {
                DB::statement("ALTER TABLE `{$table}` DROP KEY `idx_opening_from_party`, DROP COLUMN `opening_from_party`");
            }
        }
    }
};
