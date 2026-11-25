<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\LegacyOptions;
use Illuminate\Support\Facades\DB;

/**
 * The two tbl_transaction_currency sections of dailyreport.php:
 * "Received" (type 2) and "Paid" (type 1).
 *
 * DailyreportController::currencyTransactions() also adds up a sub-total per
 * payment method (Cash / Credit-Debit Card / Zelle / Cheque / Bank Wire) that
 * the legacy page never printed — the method is only shown per row, so no
 * per-method total is rendered here either.
 */
abstract class CurrencyTransactions extends ReportSection
{
    /** tbl_transaction_currency.type of this section. */
    protected static int $transactionType;

    public static function rows(array $range, int|string $branch, ?int $metal = null): array
    {
        $rows = [];
        $totalamount = 0;

        $payments = chronological_order(branch_scope(
            DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', static::$transactionType),
            'branch',
            $branch
        ))->get();

        foreach ($payments as $rowpayment) {
            // legacy used the *current* exchange rate of the currency, not the stored one
            $rate = (float) fetchcurrencyexchangerate($rowpayment->currency);
            $totalamount += ((float) $rowpayment->amount * $rate);

            $rows[] = [
                '_id' => (int) $rowpayment->id,
                'party' => self::bold(e((string) fetchpartyname($rowpayment->party))),
                'ref' => e((string) $rowpayment->transactionrefnumber),
                'method' => e(LegacyOptions::methodName($rowpayment->method)),
                'bank' => e((string) fetchaccountname($rowpayment->bank_account)),
                'amount' => self::money($rowpayment->amount, $rowpayment->currency),
            ];
        }

        $rows[] = [
            '_total' => true,
            'amount' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }

    public function sectionColumns(): array
    {
        return [
            self::cell('party', 'Party'),
            self::cell('ref', 'Transaction Ref'),
            self::cell('method', 'Method'),
            self::cell('bank', 'Bank'),
            self::cell('amount', 'Amount'),
        ];
    }

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => TransactionCurrencyResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => TransactionCurrencyResource::editUrl($record['_id'])),
        ];
    }
}
