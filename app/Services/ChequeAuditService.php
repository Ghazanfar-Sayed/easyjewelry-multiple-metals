<?php

namespace App\Services;

use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Support\ChequePayment;
use App\Support\ExpenseVat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cheque audit log — the invoice audit (InvoiceAuditService) applied to the
 * "Cheques" module (legacy enterexpense / editexpense: tbl_expense_main with its
 * tbl_expense lines): Added / Edited / Deleted / Printed events in tbl_cheque_audit with the
 * same snapshot, diff and summary rules.
 *
 * A line is one bank account paying part of the cheque (memo, amount, VAT, total).
 * Lines are re-inserted on every edit, so they are matched by bank account; a
 * changed memo or amount shows as a change of that line. Cheques have no reference
 * number: the list's Reference column shows the memo.
 */
class ChequeAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed', 'Posted', InboundMatcher::AUDIT_MATCHED, InboundMatcher::AUDIT_UNMATCHED];

    public const NOUN = 'Cheque';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_cheque_audit';

    public const DOC_ID_COLUMN = 'cheque_id';

    public const DOC_DATE_COLUMN = 'cheque_date';

    public const DOC_REF_COLUMN = 'memo';

    public const HAS_PAYMENTS = false;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_expense_main')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $lines = [];
            foreach (DB::table('tbl_expense')->where('expense_id', $id)->orderBy('id')->get() as $line) {
                $lines[] = [
                    'bank_account' => (int) $line->bank_account,
                    'line_party' => (int) $line->line_party,
                    'description' => (int) $line->line_party > 0 ? ChequePayment::partyText($line->line_party) : static::accountName($line->bank_account),
                    'barcode' => '',
                    'memo' => (string) $line->memo,
                    'subtotal' => $line->subtotal,
                    'vat' => $line->vat,
                    'total' => $line->total,
                    // FTA plan R1.2
                    'vat_recoverable' => ExpenseVat::label($line->vat_recoverable ?? 1),
                ];
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->memo,
                'date' => (string) $row->date,
                'payment' => ChequePayment::label($row->payment_mode ?? null),
                'cheque_number' => (string) ($row->chequenumber ?? ''),
                'cheque_date' => (string) ($row->chequedate ?? ''),
                'party_name' => static::partyName($row->party),
                'expense_account' => ChequePayment::fromParty($row) ? ChequePayment::partyText($row->party) : static::accountName($row->expense_account),
                'tax' => ((int) $row->taxtype === 1) ? 'Tax' : 'Tax-Free',
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'subtotal' => $row->subtotal,
                'vat' => $row->vat,
                'total' => $row->total,
                'linked' => (int) $row->closeschemedetailsidpaid > 0 ? 'Scheme closing #'.(int) $row->closeschemedetailsidpaid : '',
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Cheque audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    protected static function accountName($accountId): string
    {
        $accountId = (int) $accountId;
        if ($accountId <= 0) {
            return '';
        }
        $name = DB::table('tbl_account')->where('id', $accountId)->value('name');

        return $name === null ? 'Account #'.$accountId : trim((string) $name);
    }

    /** The "Editor" column is not compared: it is re-stamped on every edit and the audit row records who edited. */
    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Payment terms', 'key' => 'payment', 'type' => 'text'],
            ['label' => 'Cheque number', 'key' => 'cheque_number', 'type' => 'text'],
            ['label' => 'Cheque date', 'key' => 'cheque_date', 'type' => 'date'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Paid from', 'key' => 'expense_account', 'type' => 'text'],
            ['label' => 'Tax', 'key' => 'tax', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Linked to', 'key' => 'linked', 'type' => 'text'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    public static function lineFields(): array
    {
        return [
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Amount', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            // FTA plan R1.2 (older snapshots have no such field: not compared)
            ['label' => 'VAT recoverable', 'key' => 'vat_recoverable', 'type' => 'text'],
        ];
    }

    /** Lines are re-inserted on every edit: match them by the account or party they charge. */
    public static function lineIdentity(array $line): string
    {
        return (string) ChequePayment::value($line['bank_account'] ?? 0, $line['line_party'] ?? 0);
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();
        $memo = trim((string) ($line['memo'] ?? ''));

        return static::lineTitle($line)
            .($memo !== '' ? ' | '.$memo : '')
            .' | Amount '.static::formatNumber($line['subtotal'], $acc['amount'])
            .' | VAT '.static::formatNumber($line['vat'], $acc['amount'])
            .' | Total '.static::formatNumber($line['total'], $acc['amount'])
            .(($line['vat_recoverable'] ?? 'Yes') !== 'Yes' ? ' | VAT not recoverable' : '');
    }
}
