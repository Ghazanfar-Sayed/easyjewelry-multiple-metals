<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Role permissions (see App\Support\Permissions): one row per permission granted to a role.
 *
 * tbl_role.allowedurls stays the list of legacy pages a role may open, but it is now rewritten from
 * the permissions whenever a role is saved, and that list no longer fits in varchar(1000).
 *
 * The existing roles are converted from their allowedurls so nobody gains or loses access. Their
 * allowedurls is left untouched until the role is saved again. Role 1 (Admin) needs no rows: it
 * always has every permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_role_permission')) {
            DB::statement('CREATE TABLE `tbl_role_permission` (
                `id` int NOT NULL AUTO_INCREMENT,
                `role_id` int NOT NULL,
                `permission` varchar(100) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_role_permission` (`role_id`, `permission`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
        }

        DB::statement('ALTER TABLE `tbl_role` MODIFY `allowedurls` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL');

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            if (DB::table('tbl_role_permission')->where('role_id', $role->id)->exists()) {
                continue;
            }

            $permissions = Permissions::seedFromLegacyPages(explode(',', (string) $role->allowedurls), (int) $role->id);

            DB::table('tbl_role_permission')->insert(array_map(
                fn (string $permission) => ['role_id' => (int) $role->id, 'permission' => $permission],
                $permissions
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_role_permission');
        // allowedurls stays text: a value longer than 1000 characters could not be put back.
    }
};
