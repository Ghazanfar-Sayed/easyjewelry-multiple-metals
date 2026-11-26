<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metal types (new, no legacy file): tbl_metal_type is the administrator's list of metals the shop
 * trades (App\Models\MetalType, App\Support\Metal). Gold is id 1 and always exists: it cannot be
 * deleted and is priced by the karat rates (tbl_metal_rate); every other type is priced by its own
 * `rate`, the base-currency price of one PURE gram.
 *
 *   - tbl_item.metal_type_id — the metal of an item (required, every existing item is Gold)
 *   - tbl_branch_metal_type — the metals a branch trades (one or more, every existing branch Gold);
 *     its item pickers only offer those metals
 *   - tbl_fix_metal.metal_type_id, tbl_position.metal_type_id, tbl_party.metal_opening_metal_type_id —
 *     the metal of the three records that move a party's metal without an item to tell it by, so
 *     the Trial Balance can keep a sheet per metal (App\Services\MetalLedgerService)
 *
 * NOT NULL DEFAULT 1, so every existing row is Gold — what each of them has always been — and a
 * backup restored from before this migration (BackupService writes NULL as "") still reads Gold.
 * Like the rest of the legacy schema there is no foreign key; a type in use cannot be deleted (both
 * UIs and ajaxdelete check it). Existing roles get the metal_type permissions matching their
 * branch permissions (and the viewmetaltypes page with branch.view).
 */
return new class extends Migration
{
    protected const ACTIONS = ['view', 'create', 'edit', 'delete'];

    protected const PAGE = 'viewmetaltypes.php';

    /** table => column */
    protected const COLUMNS = [
        'tbl_item' => 'metal_type_id',
        'tbl_fix_metal' => 'metal_type_id',
        'tbl_position' => 'metal_type_id',
        'tbl_party' => 'metal_opening_metal_type_id',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('tbl_metal_type')) {
            DB::statement('CREATE TABLE `tbl_metal_type` (
                `id` int NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL,
                `rate` double NOT NULL DEFAULT 0,
                `editor` int DEFAULT NULL,
                `edited_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_metal_type_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

            DB::table('tbl_metal_type')->insert(['id' => 1, 'name' => 'Gold', 'rate' => 0]);
        }

        if (! Schema::hasTable('tbl_branch_metal_type')) {
            DB::statement('CREATE TABLE `tbl_branch_metal_type` (
                `branch_id` int NOT NULL,
                `metal_type_id` int NOT NULL,
                PRIMARY KEY (`branch_id`, `metal_type_id`),
                KEY `idx_branch_metal_type_metal` (`metal_type_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

            foreach (DB::table('tbl_branch')->pluck('id') as $branch) {
                DB::table('tbl_branch_metal_type')->insertOrIgnore(['branch_id' => (int) $branch, 'metal_type_id' => 1]);
            }
        }

        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` ADD `{$column}` int NOT NULL DEFAULT 1");
            }
        }

        if (! Schema::hasTable('tbl_role_permission')) {
            return;
        }

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            $granted = DB::table('tbl_role_permission')->where('role_id', $role->id)->pluck('permission')->all();

            foreach (self::ACTIONS as $action) {
                if (in_array('branch.'.$action, $granted, true)) {
                    DB::table('tbl_role_permission')->insertOrIgnore(['role_id' => (int) $role->id, 'permission' => 'metal_type.'.$action]);
                }
            }

            $pages = array_filter(explode(',', (string) $role->allowedurls));
            if (in_array('branch.view', $granted, true) && ! in_array(self::PAGE, $pages, true)) {
                DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', [...$pages, self::PAGE])]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_role_permission')) {
            DB::table('tbl_role_permission')->whereIn('permission', array_map(fn ($a) => 'metal_type.'.$a, self::ACTIONS))->delete();
        }

        foreach (DB::table('tbl_role')->where('allowedurls', 'like', '%'.self::PAGE.'%')->get() as $role) {
            $pages = array_filter(explode(',', (string) $role->allowedurls), fn ($p) => $p !== self::PAGE);
            DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', $pages)]);
        }

        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
            }
        }

        Schema::dropIfExists('tbl_branch_metal_type');
        Schema::dropIfExists('tbl_metal_type');
    }
};
