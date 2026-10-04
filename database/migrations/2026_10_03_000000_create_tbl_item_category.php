<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item categories: tbl_item_category (unique name) and an optional tbl_item.category_id.
 *
 * Like the rest of the legacy schema there is no foreign key. The backup dump (BackupService) writes
 * NULL as "", so a restored item can come back with category_id 0: every screen reads 0 as "no
 * category". A category that items still use cannot be deleted (both UIs and ajaxdelete check it).
 *
 * Existing roles get the item_category permissions matching their item permissions (and the
 * viewitemcategories page with item.view), so whoever manages items also manages their categories.
 */
return new class extends Migration
{
    protected const ACTIONS = ['view', 'create', 'edit', 'delete'];

    protected const PAGE = 'viewitemcategories.php';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_item_category')) {
            DB::statement('CREATE TABLE `tbl_item_category` (
                `id` int NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_item_category_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
        }

        if (! Schema::hasColumn('tbl_item', 'category_id')) {
            DB::statement('ALTER TABLE `tbl_item` ADD `category_id` int DEFAULT NULL, ADD KEY `idx_item_category` (`category_id`)');
        }

        if (! Schema::hasTable('tbl_role_permission')) {
            return;
        }

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            $granted = DB::table('tbl_role_permission')->where('role_id', $role->id)->pluck('permission')->all();

            foreach (self::ACTIONS as $action) {
                if (in_array('item.'.$action, $granted, true)) {
                    DB::table('tbl_role_permission')->insertOrIgnore(['role_id' => (int) $role->id, 'permission' => 'item_category.'.$action]);
                }
            }

            $pages = array_filter(explode(',', (string) $role->allowedurls));
            if (in_array('item.view', $granted, true) && ! in_array(self::PAGE, $pages, true)) {
                DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', [...$pages, self::PAGE])]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_role_permission')) {
            DB::table('tbl_role_permission')->whereIn('permission', array_map(fn ($a) => 'item_category.'.$a, self::ACTIONS))->delete();
        }

        foreach (DB::table('tbl_role')->where('allowedurls', 'like', '%'.self::PAGE.'%')->get() as $role) {
            $pages = array_filter(explode(',', (string) $role->allowedurls), fn ($p) => $p !== self::PAGE);
            DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', $pages)]);
        }

        if (Schema::hasColumn('tbl_item', 'category_id')) {
            DB::statement('ALTER TABLE `tbl_item` DROP KEY `idx_item_category`, DROP `category_id`');
        }

        Schema::dropIfExists('tbl_item_category');
    }
};
