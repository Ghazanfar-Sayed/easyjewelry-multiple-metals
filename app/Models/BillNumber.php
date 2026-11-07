<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_bill_number` table: one counter per branch for the next bill number.
 *
 * tbl_bill.id is unique across every branch while the counters are per branch and all start at 1, so a
 * counter can point at a number another branch has used. Inserting that number fails, and the Classic
 * pages used to swallow the failure and reload an empty form. So a number is never read off the counter
 * directly: next() and take() skip the used ones.
 */
class BillNumber extends Model
{
    protected $table = 'tbl_bill_number';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** The counter column of a branch; only the first four branches have one. */
    public static function column(int|string|null $branch): ?string
    {
        return match ((int) $branch) {
            1 => 'branch_1',
            2 => 'branch_2',
            3 => 'branch_3',
            4 => 'branch_4',
            default => null,
        };
    }

    /** The number the next bill of a branch gets, null without a branch. */
    public static function next(int|string|null $branch): ?int
    {
        if ((int) $branch <= 0) {
            return null;
        }

        $column = self::column($branch);

        return self::firstFree($column !== null
            ? (int) DB::table('tbl_bill_number')->where('id', 1)->value($column)
            : (int) DB::table('tbl_bill')->max('id') + 1);
    }

    /**
     * Take a number for a bill being saved, inside its transaction: $wanted (the number the page showed)
     * while it is still free, otherwise the branch's next one. Moves the counter past the number taken.
     */
    public static function take(int|string|null $branch, int|string|null $wanted = null): int
    {
        $counters = DB::table('tbl_bill_number')->where('id', 1)->lockForUpdate()->first();

        $id = (int) $wanted > 0 && ! DB::table('tbl_bill')->where('id', (int) $wanted)->exists()
            ? (int) $wanted
            : (int) self::next($branch);

        $column = self::column($branch);
        if ($column !== null && $id >= (int) ($counters->{$column} ?? 0)) {
            DB::table('tbl_bill_number')->where('id', 1)->update([$column => $id + 1]);
        }

        return $id;
    }

    /** $from when no bill has it, otherwise the first free number after the run of used ones it starts. */
    protected static function firstFree(int $from): int
    {
        $from = max($from, 1);

        if (! DB::table('tbl_bill')->where('id', $from)->exists()) {
            return $from;
        }

        return (int) DB::table('tbl_bill as t')
            ->leftJoin('tbl_bill as n', 'n.id', '=', DB::raw('t.id + 1'))
            ->whereNull('n.id')
            ->where('t.id', '>=', $from)
            ->min('t.id') + 1;
    }
}
