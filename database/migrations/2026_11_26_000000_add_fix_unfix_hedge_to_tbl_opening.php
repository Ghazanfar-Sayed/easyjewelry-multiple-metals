<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix / Unfix, Hedge and the gold Rate (Ounce) on a Metal Opening (App\Support\OpeningPricing) — the
 * header fields of Enter Bill, named like tbl_bill's:
 *
 *   tbl_opening.openingtype        1 Unfix (default: what every opening was until now) · 2 Fix
 *   tbl_opening.openinghedgetype   1 Hedge · 2 W/O Hedge (default); only an Unfix opening is hedged
 *   tbl_opening.metalozrate        Rate (Ounce), $ — 0 on an unpriced opening (Unfix W/O Hedge)
 *   tbl_opening.metalgrate         Rate (g), AED per pure gram (Rate (Ounce) / 31.1035 × $/AED)
 *   tbl_opening.metalexchangerate  Exchange Rate ($/AED)
 *   tbl_opening.exchangerate       the shareholder's currency rate when the opening was priced (1 = base)
 *   tbl_opening.totalmetalvalue    Σ line metalvalue
 *   tbl_opening_details.metalvalue the line's metal at the opening's rate, in the shareholder's currency
 *                                  (a Fix opening: what the shareholder is owed for it; a hedged one: the
 *                                  amount of its fixings). 0 on an unpriced opening
 *   tbl_fix_metal.opening_id       the opening a hedge fixing was raised from (like invoice_id / bill_id)
 *
 * The defaults make every existing opening Unfix, W/O Hedge, with no rate: every figure stays as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        $opening = [
            'openingtype' => 'int NOT NULL DEFAULT 1',
            'openinghedgetype' => 'int NOT NULL DEFAULT 2',
            'metalozrate' => 'double NOT NULL DEFAULT 0',
            'metalgrate' => 'double NOT NULL DEFAULT 0',
            'metalexchangerate' => 'double NOT NULL DEFAULT 0',
            'exchangerate' => 'double NOT NULL DEFAULT 1',
            'totalmetalvalue' => 'double NOT NULL DEFAULT 0',
        ];
        foreach ($opening as $column => $definition) {
            if (! Schema::hasColumn('tbl_opening', $column)) {
                DB::statement("ALTER TABLE `tbl_opening` ADD COLUMN `{$column}` {$definition}");
            }
        }

        if (! Schema::hasColumn('tbl_opening_details', 'metalvalue')) {
            DB::statement('ALTER TABLE `tbl_opening_details` ADD COLUMN `metalvalue` double NOT NULL DEFAULT 0');
        }

        if (! Schema::hasColumn('tbl_fix_metal', 'opening_id')) {
            DB::statement('ALTER TABLE `tbl_fix_metal` ADD COLUMN `opening_id` int NOT NULL DEFAULT 0, ADD KEY `idx_fix_metal_opening_id` (`opening_id`)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_fix_metal', 'opening_id')) {
            DB::statement('ALTER TABLE `tbl_fix_metal` DROP KEY `idx_fix_metal_opening_id`, DROP COLUMN `opening_id`');
        }

        if (Schema::hasColumn('tbl_opening_details', 'metalvalue')) {
            DB::statement('ALTER TABLE `tbl_opening_details` DROP COLUMN `metalvalue`');
        }

        foreach (['totalmetalvalue', 'exchangerate', 'metalexchangerate', 'metalgrate', 'metalozrate', 'openinghedgetype', 'openingtype'] as $column) {
            if (Schema::hasColumn('tbl_opening', $column)) {
                DB::statement("ALTER TABLE `tbl_opening` DROP COLUMN `{$column}`");
            }
        }
    }
};
