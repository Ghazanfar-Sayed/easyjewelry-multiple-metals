<?php

namespace App\Support;

use App\Filament\Support\TransactionMath;
use Illuminate\Support\Facades\DB;

/**
 * The printable voucher of a cheque (tbl_expense_main) and of a bank transfer (tbl_bank_transfer) —
 * port-era: the legacy app printed neither. Classic /chequeprint and /banktransferprint and the panel's
 * /admin/print/cheque/{id} and /admin/print/bank-transfer/{id} draw the same data on the same sheet
 * (print/partials/money-voucher), as the journal voucher does.
 *
 * @phpstan-type Voucher array{title: string, arabic: string, number: string, left: array<string, string>, right: array<string, string>, memo: string, head: list<string>, rows: list<list<string>>, total: list<string>, words: string, rowbranch: object|null}
 */
final class MoneyVoucher
{
    /** @return Voucher */
    public static function cheque(object $cheque): array
    {
        $currency = (string) fetchcurrencyabb($cheque->currency);
        $fromParty = ChequePayment::fromParty($cheque);
        $rows = DB::table('tbl_expense')->where('expense_id', $cheque->id)->orderBy('id')->get()
            ->map(fn ($line) => [
                // the columns are named backwards (ChequePayment): a line's bank_account is the account it charges
                (int) $line->line_party > 0 ? ChequePayment::partyText($line->line_party) : self::account($line->bank_account),
                (string) $line->memo, self::money($line->subtotal), self::money($line->vat), self::money($line->total),
            ])->all();

        return [
            'title' => 'Cheque Voucher',
            'arabic' => 'سند شيك',
            'number' => 'CHQ-'.$cheque->id,
            'left' => ['Voucher #' => 'CHQ-'.$cheque->id, 'Date' => (string) pdate($cheque->date, 'd/M/Y'), 'Currency' => $currency]
                + ((int) $cheque->currency !== 1 ? ['Exchange Rate' => self::rate($cheque->exchangerate)] : []),
            'right' => ['Payment terms' => (string) ChequePayment::label($cheque->payment_mode ?? null)]
                + (($number = trim((string) ($cheque->chequenumber ?? ''))) !== '' ? ['Cheque number' => $number] : [])
                + (($chequedate = (string) ($cheque->chequedate ?? '')) !== '' ? ['Cheque date' => (string) pdate($chequedate, 'd/M/Y')] : [])
                + ['Paid From' => $fromParty ? ChequePayment::partyText($cheque->party) : self::account($cheque->expense_account)]
                // the party named on a cheque an account pays
                + (! $fromParty && (int) $cheque->party > 0 ? ['Party' => (string) fetchpartyname($cheque->party)] : [])
                + ['Branch' => (string) fetchbranchname($cheque->branch), 'Creator' => (string) fetchusername($cheque->creator)],
            'memo' => (string) $cheque->memo,
            'head' => ['Account', 'Memo', 'Amount', 'VAT', 'Total'],
            'rows' => $rows,
            'total' => ['Total', '', self::money($cheque->subtotal), self::money($cheque->vat), self::money($cheque->total).' '.$currency],
            'words' => self::words($cheque->total).' '.$currency,
            'rowbranch' => self::branch($cheque->branch),
        ];
    }

    /** @return Voucher */
    public static function bankTransfer(object $transfer): array
    {
        $accounts = DB::table('tbl_account')->whereIn('id', [(int) $transfer->from_bank_account, (int) $transfer->to_bank_account])->get()->keyBy('id');
        $from = $accounts[(int) $transfer->from_bank_account] ?? null;
        $to = $accounts[(int) $transfer->to_bank_account] ?? null;
        $fromCurrency = (string) fetchcurrencyabb($from->currency ?? 0);
        $toCurrency = (string) fetchcurrencyabb($to->currency ?? 0);
        // the forms never set a transfer's branch (0): the sheet shows the paying account's branch
        $branch = (int) $transfer->branch ?: (int) ($from->branch ?? 0);

        return [
            'title' => 'Bank Transfer Voucher',
            'arabic' => 'سند تحويل بنكي',
            'number' => 'BT-'.$transfer->id,
            'left' => ['Transfer #' => 'BT-'.$transfer->id, 'Date' => (string) pdate($transfer->date, 'd/M/Y')]
                + ($fromCurrency !== $toCurrency && (float) $transfer->exchangerate > 0 ? ['Exchange Rate' => self::rate($transfer->exchangerate)] : []),
            'right' => ['Branch' => (string) fetchbranchname($branch), 'Creator' => (string) fetchusername($transfer->creator)],
            'memo' => (string) $transfer->memo,
            'head' => ['', 'Account', 'Amount'],
            'rows' => [
                [pt('From'), self::account($transfer->from_bank_account), self::money($transfer->amount).' '.$fromCurrency],
                [pt('To'), self::account($transfer->to_bank_account), self::money($transfer->to_amount).' '.$toCurrency],
            ],
            'total' => [],
            'words' => self::words($transfer->amount).' '.$fromCurrency,
            'rowbranch' => self::branch($branch),
        ];
    }

    /** May this user print a voucher made by $creator: the rule of every print sheet (Print\PrintController::guard()). */
    public static function canPrint(string $permission, mixed $creator): bool
    {
        return LegacyAccess::can($permission) && (Legacy::seesAllUsers() || (int) $creator === (int) Legacy::userId());
    }

    private static function account(mixed $id): string
    {
        return trim((string) fetchaccountname((int) $id)) ?: '-';
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, (int) cfg('amount_accuracy'));
    }

    private static function rate(mixed $value): string
    {
        return number_format((float) $value, TransactionMath::exchangeRateAccuracy());
    }

    private static function words(mixed $value): string
    {
        return ucfirst((string) PrintLocale::spellout()->format(round((float) $value, (int) cfg('amount_accuracy'))));
    }

    private static function branch(mixed $id): ?object
    {
        return DB::table('tbl_branch')->where('id', (int) $id)->first();
    }
}
