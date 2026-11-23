<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * FTA plan R1.2: "VAT not recoverable" on an expense (cheque) line — tbl_expense.vat_recoverable
 * (1 = recoverable, the default; 0 = not).
 *
 * Some input VAT cannot be recovered under the UAE rules (Executive Regulation Art. 53: entertainment of
 * people who are not employees, motor vehicles available for private use, goods and services for
 * employees' personal benefit, …). The user marks such a line on Enter / Edit Cheque in both UIs. The
 * supplier still charged the VAT, so the line keeps its VAT and SR code, but:
 *
 *  - the VAT return leaves it out of Box 9 (VatReturnService takes recoverable expense lines only);
 *  - the VAT on Expense register, the VAT Report and every VAT payable balance (VatLedger) leave it out;
 *  - the General Ledger posts the whole line (amount + VAT) to the expense account, not to VAT, and the
 *    Profit & Loss counts it as part of the cost;
 *  - the cheque's audit log shows the switch of every line (before / after).
 */
class ExpenseVat
{
    /** The posted Classic field: one per line, in the order of bank_account[]. */
    public const FIELD = 'vat_recoverable';

    /** 1 or 0 from a posted / form value: anything but "0" / false / "no" is recoverable (the default). */
    public static function flag(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 1;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        return in_array(strtolower(trim((string) $value)), ['0', 'no', 'false', 'off'], true) ? 0 : 1;
    }

    /** The flag of line $i of a Classic post. */
    public static function fromRequest(Request $request, int $i): int
    {
        $values = array_values((array) $request->input(self::FIELD, []));

        return self::flag($values[$i] ?? null);
    }

    /** What the audit log shows. */
    public static function label(mixed $flag): string
    {
        return (int) ($flag ?? 1) === 0 ? 'No (a cost)' : 'Yes';
    }
}
