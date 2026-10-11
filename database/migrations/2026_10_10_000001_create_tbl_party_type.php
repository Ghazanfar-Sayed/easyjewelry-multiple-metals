<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Party types: tbl_party_type replaces the codes hard-coded for tbl_party.type (App\Models\PartyType).
 *
 * The legacy codes keep their ids so every existing party and backup still resolves:
 *   1 Retail (no TRN) · 2 Business · 3 Partners & Equities (balance-sheet partner block) · 5 Online
 * and 4 "Equities" only when some party still carries that retired code (as a partner type).
 * New types start at 6 and behave like Business unless their flags say otherwise.
 *
 * Like the rest of the legacy schema there is no foreign key; a type that parties use cannot be
 * deleted (both UIs and ajaxdelete check it). Existing roles get the party_type permissions
 * matching their party permissions (and the viewpartytypes page with party.view).
 */
return new class extends Migration
{
    protected const ACTIONS = ['view', 'create', 'edit', 'delete'];

    protected const PAGE = 'viewpartytypes.php';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_party_type')) {
            DB::statement('CREATE TABLE `tbl_party_type` (
                `id` int NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL,
                `is_partner` tinyint(1) NOT NULL DEFAULT 0,
                `no_trn` tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_party_type_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');

            $types = [
                ['id' => 1, 'name' => 'Retail', 'is_partner' => 0, 'no_trn' => 1],
                ['id' => 2, 'name' => 'Business', 'is_partner' => 0, 'no_trn' => 0],
                ['id' => 3, 'name' => 'Partners & Equities', 'is_partner' => 1, 'no_trn' => 0],
                ['id' => 5, 'name' => 'Online', 'is_partner' => 0, 'no_trn' => 0],
            ];
            if (DB::table('tbl_party')->where('type', 4)->exists()) {
                $types[] = ['id' => 4, 'name' => 'Equities', 'is_partner' => 1, 'no_trn' => 0];
            }
            DB::table('tbl_party_type')->insert($types);

            // new types never take a legacy code (4 stays free for old "Equities" rows)
            DB::statement('ALTER TABLE `tbl_party_type` AUTO_INCREMENT = 6');
        }

        if (! Schema::hasTable('tbl_role_permission')) {
            return;
        }

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            $granted = DB::table('tbl_role_permission')->where('role_id', $role->id)->pluck('permission')->all();

            foreach (self::ACTIONS as $action) {
                if (in_array('party.'.$action, $granted, true)) {
                    DB::table('tbl_role_permission')->insertOrIgnore(['role_id' => (int) $role->id, 'permission' => 'party_type.'.$action]);
                }
            }

            $pages = array_filter(explode(',', (string) $role->allowedurls));
            if (in_array('party.view', $granted, true) && ! in_array(self::PAGE, $pages, true)) {
                DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', [...$pages, self::PAGE])]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_role_permission')) {
            DB::table('tbl_role_permission')->whereIn('permission', array_map(fn ($a) => 'party_type.'.$a, self::ACTIONS))->delete();
        }

        foreach (DB::table('tbl_role')->where('allowedurls', 'like', '%'.self::PAGE.'%')->get() as $role) {
            $pages = array_filter(explode(',', (string) $role->allowedurls), fn ($p) => $p !== self::PAGE);
            DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', $pages)]);
        }

        Schema::dropIfExists('tbl_party_type');
    }
};
