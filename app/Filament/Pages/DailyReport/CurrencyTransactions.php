<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\LegacyOptions;
use App\Support\CurrencyTransactionKind;
use App\Support\PaymentRate;
use Illuminate\Support\Facades\DB;

/**
 * The two tbl_transaction_currency sections of dailyreport.php:
 * "Received" (type 2) and "Paid" (type 1).
 *
 * DailyreportController::currencyTransactions() also adds up a sub-total per
 * payment method (Cash / Credit-Debit Card / Zelle / Cheque / Bank Wire) that
 * the legacy page never printed — the method is only shown per row, so no
 * per-method total is rendered here either.
 *
 * A P2P currency transaction (App\Support\CurrencyTransactionKind, stored type 2) shows in both
 * sections, each side in its own currency: "Received" lists the From party ("P2P to <To>", the amount),
 * "Paid" the To party ("P2P from <From>", the To amount). No money passed through a bank or the
 * till, so neither side is added to the section total.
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
            DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', static::$transactionType)->where('to_party', 0),
            'branch',
            $branch
        ))->get();

        foreach ($payments as $rowpayment) {
            // a payment converts at its own stored rate (PaymentRate); a row saved before the rate
            // was kept (NULL) at the currency's current rate, as the legacy page did
            $rate = PaymentRate::of($rowpayment->exchangerate, (float) fetchcurrencyexchangerate($rowpayment->currency));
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

        // P2P: the From side under Received, the To side under Paid (not in the total)
        $p2ps = chronological_order(branch_scope(
            DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('to_party', '<>', 0),
            'branch',
            $branch
        ))->get();
        $received = static::$transactionType === CurrencyTransactionKind::P2P_TYPE;

        foreach ($p2ps as $rowp2p) {
            $rows[] = [
                '_id' => (int) $rowp2p->id,
                'party' => self::bold(e((string) fetchpartyname($received ? $rowp2p->party : $rowp2p->to_party)))
                    .' <small>('.e($received ? 'P2P to '.fetchpartyname($rowp2p->to_party) : 'P2P from '.fetchpartyname($rowp2p->party)).')</small>',
                'ref' => e((string) $rowp2p->transactionrefnumber),
                'method' => e('P2P'),
                'bank' => '-',
                'amount' => $received
                    ? self::money($rowp2p->amount, $rowp2p->currency)
                    : self::money(CurrencyTransactionKind::toAmountOf($rowp2p), CurrencyTransactionKind::partyCurrency($rowp2p->to_party)),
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
