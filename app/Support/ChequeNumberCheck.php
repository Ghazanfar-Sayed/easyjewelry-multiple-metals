<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: a cheque number used twice on one bank account, as QuickBooks warns of it. Saving Enter
 * Cheque stops and tells where the number is already used; the user goes back, or uses it anyway
 * (the Classic form's FIELD, the panel's WarnsOfUsedChequeNumber).
 *
 * A bank account is one cheque book, so the cheques paid from it with a currency transaction count too. The same
 * number on another bank is no duplicate, and leading zeros make no difference (000123 = 123).
 */
final class ChequeNumberCheck
{
    /** The Classic form's "use it anyway": the key() it was answered for, so a changed number or bank is asked again. */
    public const FIELD = 'chequenumber_anyway';

    /** tbl_transaction_currency.type of money paid out. */
    private const PAID = 1;

    /** What an answer is for: this number on this bank. */
    public static function key(mixed $bank, mixed $number): string
    {
        return (int) $bank.':'.trim((string) $number);
    }

    /**
     * The warning when the number is already used on the bank, or null. $id: the cheque being edited, which is not
     * its own duplicate, and is not asked about again while its number and bank stay as saved.
     */
    public static function warning(mixed $mode, mixed $bank, mixed $number, ?int $id = null): ?string
    {
        $number = ChequePayment::number($mode, $number);
        if ($number === '' || (int) $bank <= 0) {
            return null;
        }

        if ($id !== null) {
            $saved = DB::table('tbl_expense_main')->where('id', $id)->first(['expense_account', 'chequenumber']);
            if ($saved !== null && self::key($saved->expense_account, $saved->chequenumber) === self::key($bank, $number)) {
                return null;
            }
        }

        $used = self::used((int) $bank, $number, $id);

        return $used === null ? null : 'Cheque number '.$number.' is already used on '.$used.'. Do you want to use it anyway?';
    }

    /** The latest document of the bank with this cheque number: "Voucher #12 (01/12/2026, Al Noor, 1,050.00 AED)". */
    private static function used(int $bank, string $number, ?int $id): ?string
    {
        $same = fn ($query) => $query->where('chequenumber', '<>', '')
            ->whereRaw("trim(leading '0' from trim(chequenumber)) = ?", [ltrim($number, '0')])->orderByDesc('id');

        $row = $same(DB::table('tbl_expense_main')->where('expense_account', $bank)->whereIn('payment_mode', [ChequePayment::BUY_AND_PAY, ChequePayment::PDC]))
            ->when($id !== null, fn ($query) => $query->where('id', '<>', $id))->first(['id', 'date', 'party', 'total as amount', 'currency']);
        $name = 'Voucher';

        if ($row === null) {
            $row = $same(DB::table('tbl_transaction_currency')->where('bank_account', $bank)->where('type', self::PAID)->whereIn('method', [PostDatedCheque::METHOD_CHEQUE, PostDatedCheque::METHOD_PDC]))
                ->first(['id', 'date', 'party', 'amount', 'currency']);
            $name = 'Currency Transaction';
        }
        if ($row === null) {
            return null;
        }

        $party = (int) $row->party > 0 ? trim((string) fetchpartyname($row->party)) : '';

        return $name.' #'.$row->id.' ('.implode(', ', array_filter([
            date('d/m/Y', strtotime((string) $row->date)),
            $party,
            number_format((float) $row->amount, (int) cfg('amount_accuracy')).' '.fetchcurrencyabb($row->currency),
        ])).')';
    }
}
