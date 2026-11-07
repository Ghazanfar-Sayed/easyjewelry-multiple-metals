<?php

use App\Models\Party;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shareholders: a default partner party per branch and a "From" on the metal opening.
 *
 *  - tbl_party.is_system marks a branch's default shareholder: it can be edited but not deleted
 *    (Party::ensureShareholders() picks the branch's first partner party, or adds one);
 *  - tbl_opening.from_party is the shareholder the stock came from. It credits that party with the
 *    weight and making of the opening (fetchpartbals()); 0 is an opening from before this column,
 *    which moves no party, as it always did;
 *  - tbl_opening.locked keeps an opening as it is: editing one re-creates its pieces (new barcode
 *    numbers, one description and making for the whole line), which an opening of stock already
 *    tagged and on the shelves must never do.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_party', 'is_system')) {
            DB::statement('ALTER TABLE `tbl_party` ADD COLUMN `is_system` tinyint(1) NOT NULL DEFAULT 0');
        }

        if (! Schema::hasColumn('tbl_opening', 'from_party')) {
            DB::statement('ALTER TABLE `tbl_opening` ADD COLUMN `from_party` int NOT NULL DEFAULT 0, ADD KEY `idx_opening_from_party` (`from_party`)');
        }

        if (! Schema::hasColumn('tbl_opening', 'locked')) {
            DB::statement('ALTER TABLE `tbl_opening` ADD COLUMN `locked` tinyint(1) NOT NULL DEFAULT 0');
        }

        Party::ensureShareholders();
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_opening', 'locked')) {
            DB::statement('ALTER TABLE `tbl_opening` DROP COLUMN `locked`');
        }

        if (Schema::hasColumn('tbl_opening', 'from_party')) {
            DB::statement('ALTER TABLE `tbl_opening` DROP KEY `idx_opening_from_party`, DROP COLUMN `from_party`');
        }

        // the default rows stay: they are ordinary partner parties without the flag
        if (Schema::hasColumn('tbl_party', 'is_system')) {
            DB::statement('ALTER TABLE `tbl_party` DROP COLUMN `is_system`');
        }
    }
};
