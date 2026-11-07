<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VAT codes: tbl_vat_code (unique code, name, rate %) and an optional tbl_item.vat_code_id.
 *
 * A code with a rate above 0 is taxable, one at 0 is not (App\Models\VatCode::taxable()); an item
 * with a code takes its tbl_item.taxable flag from it, so the invoice / bill line VAT keeps working
 * from the flag as before. Seeded with the UAE codes (SR at the configured VAT rate, ZR, EX, OS),
 * and every item gets SR when taxable and ZR when not — investment gold (24K, 99.5% and finer) is
 * zero rated, which is what the karat presets already set.
 *
 * Like the rest of the legacy schema there is no foreign key; 0 (a backup restore turns NULL into
 * "") reads as "no code". A code that items still use cannot be deleted (both UIs and ajaxdelete).
 *
 * Existing roles get the vat_code permissions matching their item permissions (and the viewvatcodes
 * page with item.view), as for the item categories.
 */
return new class extends Migration
{
    protected const ACTIONS = ['view', 'create', 'edit', 'delete'];

    protected const PAGE = 'viewvatcodes.php';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_vat_code')) {
            DB::statement('CREATE TABLE `tbl_vat_code` (
                `id` int NOT NULL AUTO_INCREMENT,
                `code` varchar(20) NOT NULL,
                `name` varchar(100) NOT NULL,
                `rate` decimal(5,2) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_vat_code_code` (`code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');

            $rate = Schema::hasColumn('tbl_config', 'vat_rate') ? (float) DB::table('tbl_config')->value('vat_rate') : 5.0;

            DB::table('tbl_vat_code')->insert([
                ['code' => 'SR', 'name' => 'Standard Rated', 'rate' => $rate > 0 ? $rate : 5.0],
                ['code' => 'ZR', 'name' => 'Zero Rated', 'rate' => 0],
                ['code' => 'EX', 'name' => 'Exempt', 'rate' => 0],
                ['code' => 'OS', 'name' => 'Out of Scope', 'rate' => 0],
            ]);
        }

        if (! Schema::hasColumn('tbl_item', 'vat_code_id')) {
            DB::statement('ALTER TABLE `tbl_item` ADD `vat_code_id` int DEFAULT NULL, ADD KEY `idx_item_vat_code` (`vat_code_id`)');

            $codes = DB::table('tbl_vat_code')->pluck('id', 'code');
            if (isset($codes['SR'], $codes['ZR'])) {
                DB::table('tbl_item')->where('taxable', 1)->update(['vat_code_id' => $codes['SR']]);
                DB::table('tbl_item')->where('taxable', '<>', 1)->update(['vat_code_id' => $codes['ZR']]);
            }
        }

        if (! Schema::hasTable('tbl_role_permission')) {
            return;
        }

        foreach (DB::table('tbl_role')->where('id', '<>', 1)->get() as $role) {
            $granted = DB::table('tbl_role_permission')->where('role_id', $role->id)->pluck('permission')->all();

            foreach (self::ACTIONS as $action) {
                if (in_array('item.'.$action, $granted, true)) {
                    DB::table('tbl_role_permission')->insertOrIgnore(['role_id' => (int) $role->id, 'permission' => 'vat_code.'.$action]);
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
            DB::table('tbl_role_permission')->whereIn('permission', array_map(fn ($a) => 'vat_code.'.$a, self::ACTIONS))->delete();
        }

        foreach (DB::table('tbl_role')->where('allowedurls', 'like', '%'.self::PAGE.'%')->get() as $role) {
            $pages = array_filter(explode(',', (string) $role->allowedurls), fn ($p) => $p !== self::PAGE);
            DB::table('tbl_role')->where('id', $role->id)->update(['allowedurls' => implode(',', $pages)]);
        }

        if (Schema::hasColumn('tbl_item', 'vat_code_id')) {
            DB::statement('ALTER TABLE `tbl_item` DROP KEY `idx_item_vat_code`, DROP `vat_code_id`');
        }

        Schema::dropIfExists('tbl_vat_code');
    }
};
