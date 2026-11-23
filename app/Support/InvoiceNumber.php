<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Sales invoice numbers (FTA plan F10): tbl_invoice_number keeps one counter per branch (branch_1 …
 * branch_4). The number is taken inside the save transaction with the counter row locked, so two
 * invoices saved at the same moment never get the same number or fail on it, and a number another
 * invoice already has is skipped (like App\Models\BillNumber for bills).
 */
final class InvoiceNumber
{
    /** The counter column of a branch; only the first four branches have one. */
    public static function column(int|string|null $branch): ?string
    {
        $branch = (int) $branch;

        return ($branch >= 1 && $branch <= 4) ? 'branch_'.$branch : null;
    }

    /** The number the next invoice of a branch gets (what the create pages show), null without a counter. */
    public static function next(int|string|null $branch): ?int
    {
        $column = self::column($branch);
        if ($column === null) {
            return null;
        }

        $counter = DB::table('tbl_invoice_number')->where('id', 1)->value($column);

        return $counter === null ? null : self::firstFree((int) $counter);
    }

    /**
     * Take a number for an invoice being saved — call it inside the save transaction: $wanted (the
     * number the page showed) while it is still free, otherwise the branch's next free one. Moves the
     * counter past the number taken. Null when the branch has no counter.
     */
    public static function take(int|string|null $branch, int|string|null $wanted = null): ?int
    {
        $column = self::column($branch);
        if ($column === null) {
            return null;
        }

        $counters = DB::table('tbl_invoice_number')->where('id', 1)->lockForUpdate()->first();
        if ($counters === null) {
            return null;
        }

        $id = (int) $wanted > 0 && ! DB::table('tbl_invoice')->where('id', (int) $wanted)->exists()
            ? (int) $wanted
            : self::firstFree((int) $counters->{$column});

        if ($id >= (int) $counters->{$column}) {
            DB::table('tbl_invoice_number')->where('id', 1)->update([$column => $id + 1]);
        }

        return $id;
    }

    /** $from when no invoice has it, otherwise the first free number after the run of used ones it starts. */
    private static function firstFree(int $from): int
    {
        $from = max($from, 1);

        if (! DB::table('tbl_invoice')->where('id', $from)->exists()) {
            return $from;
        }

        return (int) DB::table('tbl_invoice as t')
            ->leftJoin('tbl_invoice as n', 'n.id', '=', DB::raw('t.id + 1'))
            ->whereNull('n.id')
            ->where('t.id', '>=', $from)
            ->min('t.id') + 1;
    }
}
