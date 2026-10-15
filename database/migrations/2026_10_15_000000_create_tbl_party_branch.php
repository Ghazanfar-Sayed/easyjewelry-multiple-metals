<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parties in several branches (App\Models\Party): tbl_party.branch keeps the party's first branch
 * (0 = every branch, also branches added later) and tbl_party_branch lists its other branches.
 * Existing parties belong to their single tbl_party.branch, so nothing is copied. Like the rest of
 * the legacy schema there is no foreign key; the rows go with the party / branch (ajaxdelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_party_branch')) {
            return;
        }

        // utf8mb4_unicode_ci: production runs MariaDB, which lacks the MySQL 8 0900 collations.
        DB::statement('CREATE TABLE `tbl_party_branch` (
            `party_id` int NOT NULL,
            `branch_id` int NOT NULL,
            PRIMARY KEY (`party_id`, `branch_id`),
            KEY `idx_party_branch_branch` (`branch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_party_branch');
    }
};
