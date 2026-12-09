<?php

use App\Support\PurchaseFixingPosting;
use App\Support\PurchaseFixingPremium;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tbl_journal.purchase_fixing_id: the premium journal a Fixing & Premium voucher posts to the
 * Premium & Discount account (App\Support\PurchaseFixingPremium) links back to it, like
 * tbl_fix_metal.purchase_fixing_id. Existing vouchers are moved over: their fixing loses the premium
 * and discount, and those get their journals, so the party's balance stays exactly as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_journal', 'purchase_fixing_id')) {
            DB::statement('ALTER TABLE `tbl_journal` ADD `purchase_fixing_id` int NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE `tbl_journal` ADD INDEX `tbl_journal_purchase_fixing_id_index` (`purchase_fixing_id`)');
        }

        if (! Schema::hasTable('tbl_purchase_fixing')) {
            return;
        }

        foreach (DB::table('tbl_purchase_fixing')->orderBy('id')->get() as $voucher) {
            $post = [
                'branch' => $voucher->branch,
                'party' => $voucher->party,
                'currency' => $voucher->currency,
                'exchangerate' => $voucher->exchangerate,
                'date' => $voucher->date,
                'position' => $voucher->position,
                'discount' => $voucher->discount,
            ];
            $computed = ['premium_value' => $voucher->premium_value];

            if ((abs((float) $voucher->premium_value) < 0.0000001 && abs((float) $voucher->discount) < 0.0000001)
                || DB::table('tbl_journal')->where('purchase_fixing_id', $voucher->id)->exists()) {
                continue;
            }

            DB::table('tbl_fix_metal')->where('purchase_fixing_id', $voucher->id)->update([
                'amount' => PurchaseFixingPosting::documentAmount((float) $voucher->net_amount - PurchaseFixingPremium::share($post, $computed), $voucher->exchangerate),
            ]);

            PurchaseFixingPremium::post((int) $voucher->id, $post, $computed, (int) $voucher->creator);
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('tbl_journal', 'purchase_fixing_id')) {
            return;
        }

        // the premium back into the fixing, its journal gone
        if (Schema::hasTable('tbl_purchase_fixing')) {
            foreach (DB::table('tbl_purchase_fixing')->get() as $voucher) {
                DB::table('tbl_fix_metal')->where('purchase_fixing_id', $voucher->id)->update([
                    'amount' => PurchaseFixingPosting::documentAmount($voucher->net_amount, $voucher->exchangerate),
                ]);
            }
        }
        DB::table('tbl_journal')->where('purchase_fixing_id', '>', 0)->delete();

        DB::statement('ALTER TABLE `tbl_journal` DROP INDEX `tbl_journal_purchase_fixing_id_index`');
        DB::statement('ALTER TABLE `tbl_journal` DROP COLUMN `purchase_fixing_id`');
    }
};
