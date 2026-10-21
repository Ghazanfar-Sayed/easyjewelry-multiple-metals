<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The making RATE of non-barcoded stock — `tbl_item_nonbarcode.unitmaking`.
 *
 * Until now only BARCODED stock carried a making charge: `tbl_item_barcode.unitmaking`, a rate per
 * gross gram, with the total making ALWAYS derived in SQL as `unitmaking * gweight` (the house
 * rule — a live making amount is never stored). Non-barcoded stock had no rate anywhere, so
 * App\Services\MetalRevaluationWriter::nonBarcodeLine() had to take the "old" making amount from
 * the browser, "Metal Stock Making" on the balance sheet counted barcodes only, and Branch Stock
 * printed 0 making against every non-barcodeable item by documented design. This column is what
 * that design was waiting for (the revaluation migration called it "release 3,
 * tbl_item_making_rate" — a separate table was considered and rejected, see below).
 *
 * ONE column, mirroring `tbl_item_barcode` exactly: the RATE is stored, the amount is derived as
 * `unitmaking * rem_gweight`. A second `totalmaking` column is deliberately NOT added — on a
 * running balance that is a live figure, and the house rule exists precisely so a live amount
 * cannot go stale against the weight beside it. The transaction detail tables
 * (`tbl_bill_details` etc.) do carry both, but those are immutable document lines, not a balance.
 * A separate `tbl_item_making_rate(item_id, branch, unitmaking)` was rejected because every report
 * that needs a non-barcode making total has to reach `rem_gweight` anyway, so it would have added
 * a join and a second write path without removing one — and one row holding both cannot drift
 * from itself.
 *
 * It must be read as an AGGREGATE. "Stock of item X in branch Y" is a SUM, not a row — the legacy
 * rule (ExchangeMath::adjustNonBarcodeStock()) inserts a second signed-delta row whenever the row
 * count for the pair is not exactly 1 — so:
 *
 *     making         = SUM(unitmaking * rem_gweight)
 *     aggregate rate = SUM(unitmaking * rem_gweight) / SUM(rem_gweight)     (weighted average)
 *
 * fetchnonbarcodemakingrate() in app/Support/helpers.php is that aggregate, and the INVARIANT the
 * writer maintains is that every row of one item + branch carries the SAME rate:
 * MetalRevaluationWriter::post() SETs it on all of them AFTER the weight delta, so a row the delta
 * has just inserted is covered too. With that invariant the weighted average is exactly the stored
 * rate and the derived making matches the revaluation document to the last fils. The read stays an
 * average rather than "the first row's rate" so that it can never disagree with the
 * SUM(unitmaking * rem_gweight) every report derives, whatever the rows happen to hold.
 *
 * Legacy conventions kept: a raw DB::statement ALTER guarded by hasTable/hasColumn, no foreign
 * keys, `double` like every other weight/amount column in this schema, and an explicit
 * `NOT NULL DEFAULT 0` so the write sites that do not name the column still insert.
 *
 * NOTE on charset: tbl_item_nonbarcode is a legacy dump table, utf8mb3 / utf8mb3_unicode_ci
 * (database/schema/easyjewelry.sql). A `double` carries no character set, so this ALTER cannot
 * fight that — and must never be given one, nor a CONVERT TO CHARACTER SET: converting a legacy
 * table here would silently re-write every varchar in the schema's oldest tables.
 *
 * The index is the one this table never had (it is absent from
 * 2026_10_11_000000_add_report_indexes.php): only a PRIMARY KEY existed, while every read in the
 * app — the stock aggregate, the revaluation line, the reports — is
 * `WHERE item_id = ? AND branch = ?`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_item_nonbarcode')) {
            return;
        }

        if (! Schema::hasColumn('tbl_item_nonbarcode', 'unitmaking')) {
            DB::statement('ALTER TABLE `tbl_item_nonbarcode`
                ADD `unitmaking` double NOT NULL DEFAULT 0 AFTER `rem_pweight`');
        }

        if (! Schema::hasIndex('tbl_item_nonbarcode', 'idx_item_nonbarcode_item_branch')) {
            Schema::table('tbl_item_nonbarcode', fn (Blueprint $table) => $table->index(
                ['item_id', 'branch'], 'idx_item_nonbarcode_item_branch'
            ));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_item_nonbarcode')) {
            return;
        }

        if (Schema::hasIndex('tbl_item_nonbarcode', 'idx_item_nonbarcode_item_branch')) {
            Schema::table('tbl_item_nonbarcode', fn (Blueprint $table) => $table->dropIndex('idx_item_nonbarcode_item_branch'));
        }

        if (Schema::hasColumn('tbl_item_nonbarcode', 'unitmaking')) {
            DB::statement('ALTER TABLE `tbl_item_nonbarcode` DROP COLUMN `unitmaking`');
        }
    }
};
