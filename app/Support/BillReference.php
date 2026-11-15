<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * FTA plan F10 (input controls: "detect and prevent duplicate data, e.g. a transaction with the same
 * invoice number as an earlier one"): a supplier's invoice number (tbl_bill.billrefnumber) is entered
 * on one bill of that supplier only. A blank reference is not checked.
 */
final class BillReference
{
    /** Null when the reference may be saved; otherwise the message naming the bill that has it. */
    public static function duplicateError(int|string|null $party, mixed $reference, int|string|null $billId = null): ?string
    {
        $reference = trim((string) $reference);
        if ($reference === '' || (int) $party <= 0) {
            return null;
        }

        $other = DB::table('tbl_bill')
            ->where('party', (int) $party)
            ->whereRaw('trim(billrefnumber) = ?', [$reference])
            ->when((int) $billId > 0, fn ($q) => $q->where('id', '<>', (int) $billId))
            ->orderBy('id')
            ->first(['id', 'billtype', 'date']);

        return $other === null ? null : sprintf(
            'This supplier\'s invoice %s is already entered on bill %s of %s.',
            $reference, ReturnNote::billNumber($other), date('d/m/Y', strtotime((string) $other->date)),
        );
    }
}
