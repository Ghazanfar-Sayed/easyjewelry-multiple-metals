<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates every legacy Easy Jewelry table (tbl_*) exactly as the original
 * application defined them, plus the two Shopify availability triggers.
 *
 * The DDL lives in database/schema/easyjewelry.sql so it can be diffed
 * against the production database. Every CREATE uses IF NOT EXISTS, so this
 * migration is safe to run against a database that already holds the data.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('schema/easyjewelry.sql'));

        foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
            if ($statement === '' || str_starts_with($statement, '--') || str_starts_with($statement, '/*')) {
                continue;
            }
            DB::unprepared($statement.';');
        }

        // Triggers that queue Shopify availability updates (tbl_availabilitychange).
        DB::unprepared('DROP TRIGGER IF EXISTS `availabilityischanged`');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER `availabilityischanged` AFTER UPDATE ON `tbl_item_barcode` FOR EACH ROW
IF (NEW.available <> OLD.available OR NEW.layaway <> OLD.layaway OR NEW.shopifyid <> OLD.shopifyid) AND NEW.shopifyid != 0 THEN
    INSERT INTO tbl_availabilitychange (barcode, shopifyid) VALUES (NEW.barcode, NEW.shopifyid);
END IF
SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS `availabilityischangeddelete`');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER `availabilityischangeddelete` AFTER DELETE ON `tbl_item_barcode` FOR EACH ROW
IF OLD.shopifyid != 0 THEN
    INSERT INTO tbl_availabilitychange (barcode, shopifyid) VALUES (OLD.barcode, OLD.shopifyid);
END IF
SQL);

        // Singleton rows the legacy code expects to exist.
        if (! DB::table('tbl_backup')->where('id', 1)->exists()) {
            DB::table('tbl_backup')->insert(['id' => 1, 'last_backup' => now()]);
        }
        if (! DB::table('tbl_invoice_number')->where('id', 1)->exists()) {
            DB::table('tbl_invoice_number')->insert(['id' => 1, 'branch_1' => 1, 'branch_2' => 1, 'branch_3' => 1, 'branch_4' => 1]);
        }
        if (! DB::table('tbl_bill_number')->where('id', 1)->exists()) {
            DB::table('tbl_bill_number')->insert(['id' => 1, 'branch_1' => 1, 'branch_2' => 1, 'branch_3' => 1, 'branch_4' => 1]);
        }
        if (! DB::table('tbl_config')->where('id', 1)->exists()) {
            DB::table('tbl_config')->insert([
                'id' => 1, 'company_name' => 'Easy Jewelry', 'website' => '', 'trn' => '', 'cookie_lifetime' => 24,
                'backup_email' => '', 'backup_frequency' => 24, 'exchange_rate_accuracy' => 4, 'weight_accuracy' => 3,
                'amount_accuracy' => 2, 'vat_rate' => 5, 'grams_per_ounce_rate' => 31.1035, 'usd_aed_rate' => 3.674,
                'logopicid' => 0, 'widelogopicid' => 0, 'widelogoarpicid' => 0, 'faviconid' => 0, 'metal_rate' => 0, 'actual_metal_rate' => 0,
            ]);
        }
        if (! DB::table('tbl_role')->exists()) {
            DB::table('tbl_role')->insert([
                ['id' => 1, 'name' => 'Admin', 'allowedurls' => ''],
                ['id' => 2, 'name' => 'Salesman', 'allowedurls' => 'createinvoice.php,viewinvoices.php,viewinvoice.php,invoice.php'],
                ['id' => 3, 'name' => 'Shopify', 'allowedurls' => 'shopifyactive.php,shopifytobeadded.php,shopifyinvalid.php'],
            ]);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS `availabilityischanged`');
        DB::unprepared('DROP TRIGGER IF EXISTS `availabilityischangeddelete`');

        $sql = file_get_contents(database_path('schema/easyjewelry.sql'));
        preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)`/', $sql, $m);
        Schema::disableForeignKeyConstraints();
        foreach ($m[1] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();
    }
};
