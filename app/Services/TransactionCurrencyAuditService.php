<?php

namespace App\Services;

use App\Support\CurrencyTransactionKind;
use App\Support\PostDatedCheque;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Currency transaction (currency payment / receipt voucher) audit log — the invoice
 * audit (InvoiceAuditService) applied to tbl_transaction_currency: Added / Edited /
 * Deleted / Printed events in tbl_transaction_currency_audit with the same snapshot,
 * diff and summary rules. A voucher is a single row (no lines, no payments list).
 *
 * The same table also holds the payments that invoices, bills, schemes, layaways and
 * orders write for themselves. Invoice and bill payments are logged here as well, by
 * the invoice / bill audit (InvoiceAuditService::recordLinkedPayments()) whenever the
 * document is added, edited or deleted; the "Linked to" field names the document.
 * Scheme, layaway and order payments are not (yet) — only the currency-transaction
 * pages' own writes of those are.
 */
class TransactionCurrencyAuditService extends InvoiceAuditService
{
    public const NOUN = 'Currency transaction';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_transaction_currency_audit';

    public const DOC_ID_COLUMN = 'transaction_currency_id';

    public const DOC_DATE_COLUMN = 'transaction_date';

    public const DOC_REF_COLUMN = 'transactionrefnumber';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const TOTAL_LABEL = 'Amount';

    /** The exchange rate (tbl_transaction_currency.exchangerate, FTA plan R1.5) came after the first snapshots. */
    /** So are the P2P To party / To amount (App\Support\CurrencyTransactionKind, 2026-12-03). */
    protected const NEWER_HEADER_FIELDS = ['exchange_rate', 'to_party', 'to_amount'];

    /** Link columns of tbl_transaction_currency => label of the document they point at. */
    public const LINKS = [
        'invoiceidpaid' => 'Invoice',
        'invoiceidpaidvat' => 'Invoice VAT',
        'billidpaid' => 'Bill',
        'billidpaidvat' => 'Bill VAT',
        'purchasereturnidpaid' => 'Purchase return',
        'purchasereturnidpaidvat' => 'Purchase return VAT',
        'layawayidpaid' => 'Layaway',
        'schemedetailsidpaid' => 'Scheme payment',
        'closeschemedetailsidpaid' => 'Scheme closing',
    ];

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_transaction_currency')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $linked = [];
            foreach (static::LINKS as $column => $label) {
                if ((int) ($row->{$column} ?? 0) > 0) {
                    $linked[] = $label.' #'.(int) $row->{$column};
                }
            }

            $isCheque = PostDatedCheque::isChequeMethod($row->method);
            $isP2p = CurrencyTransactionKind::isP2p($row);
            $account = (string) (DB::table('tbl_account')->where('id', $row->bank_account)->value('name') ?? '');

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->transactionrefnumber,
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'type' => $isP2p ? 'P2P' : match ((int) $row->type) {
                    1 => 'Pay',
                    2 => 'Receive',
                    default => 'Type #'.(int) $row->type,
                },
                'method' => static::paymentMethodName($row->method),
                'account' => $account !== '' ? $account : ((int) $row->bank_account > 0 ? 'Account #'.(int) $row->bank_account : ''),
                // only meaningful for cheques; the forms store 1970-01-01 / blank otherwise
                'cheque_number' => $isCheque ? (string) $row->chequenumber : '',
                'cheque_date' => $isCheque ? (string) $row->chequedate : '',
                'total' => $row->amount,
                // P2P: the To party and what it is credited with, in its own currency
                'to_party' => $isP2p ? static::partyName($row->to_party) : '',
                'to_amount' => $isP2p ? CurrencyTransactionKind::toAmountOf($row) : '',
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                // the rate the payment is made at (App\Support\PaymentRate); blank for one saved before it was kept
                'exchange_rate' => $row->exchangerate ?? '',
                'linked' => implode(', ', $linked),
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Currency transaction audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** A payment saved before its rate was kept has none: shown blank, not as 0. */
    public static function displayValue($value, string $type): string
    {
        if (in_array($type, ['rate', 'amount'], true) && ($value === null || $value === '')) {
            return '';
        }

        return parent::displayValue($value, $type);
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'To party', 'key' => 'to_party', 'type' => 'text'],
            ['label' => 'Method', 'key' => 'method', 'type' => 'text'],
            ['label' => 'Account', 'key' => 'account', 'type' => 'text'],
            ['label' => 'Cheque number', 'key' => 'cheque_number', 'type' => 'text'],
            ['label' => 'Cheque date', 'key' => 'cheque_date', 'type' => 'date'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Amount', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'To amount', 'key' => 'to_amount', 'type' => 'amount'],
            ['label' => 'Linked to', 'key' => 'linked', 'type' => 'text'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }
}
