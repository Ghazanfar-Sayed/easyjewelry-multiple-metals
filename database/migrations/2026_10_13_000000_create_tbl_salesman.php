<?php

use App\Models\Salesman;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salesmen: tbl_salesman replaces the users the invoice "Salesman" select used to list
 * (App\Models\Salesman). Same details as a user without role / password, plus Active / Inactive.
 *
 * The legacy app stored a user id in tbl_invoice.salesman, so the salesman users are copied over with
 * the same id (Salesman::seedFromUsers()): active Salesman-role users stay active, any other user an
 * invoice names is kept as inactive so old invoices still print the right name. New salesmen continue
 * after the highest copied id. Like the rest of the legacy schema there is no foreign key; a salesman
 * an invoice uses is made inactive instead of deleted.
 *
 * Existing roles get the salesman permissions matching their user permissions (and the viewsalesmen
 * page with user.view).
 */
return new class extends Migration
{
    protected const ACTIONS = ['view', 'create', 'edit', 'delete'];

    protected const PAGE = 'viewsalesmen.php';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_salesman')) {
            // utf8mb4_unicode_ci: production runs MariaDB, which lacks the MySQL 8 0900 collations.
            DB::statement('CREATE TABLE `tbl_salesman` (
                `id` int NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL,
                `email` varchar(100) DEFAULT NULL,
                `branch` int NOT NULL DEFAULT 0,
                `active` tinyint(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_salesman_name` (`name`),
                UNIQUE KEY `uniq_salesman_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

            Salesman::seedFromUsers();
        }

        if (! Schema::hasTable('tbl_role_permission')) {
            return;
        }

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            $granted = DB::table('tbl_role_permission')->where('role_id', $role->id)->pluck('permission')->all();

            foreach (self::ACTIONS as $action) {
                if (in_array('user.'.$action, $granted, true)) {
                    DB::table('tbl_role_permission')->insertOrIgnore(['role_id' => (int) $role->id, 'permission' => 'salesman.'.$action]);
                }
            }

            $pages = array_filter(explode(',', (string) $role->allowedurls));
            if (in_array('user.view', $granted, true) && ! in_array(self::PAGE, $pages, true)) {
                DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', [...$pages, self::PAGE])]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_role_permission')) {
            DB::table('tbl_role_permission')->whereIn('permission', array_map(fn ($a) => 'salesman.'.$a, self::ACTIONS))->delete();
        }

        foreach (DB::table('tbl_role')->where('allowedurls', 'like', '%'.self::PAGE.'%')->get() as $role) {
            $pages = array_filter(explode(',', (string) $role->allowedurls), fn ($p) => $p !== self::PAGE);
            DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', $pages)]);
        }

        Schema::dropIfExists('tbl_salesman');
    }
};
