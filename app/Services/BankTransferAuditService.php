<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bank transfer audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_bank_transfer: Added / Edited / Deleted / Printed events in tbl_bank_transfer_audit with
 * the same snapshot, diff and summary rules. A transfer is a single row (no lines,
 * no payments, no reference number or party).
 *
 * The list's reference column shows the memo, its party column the "from -> to"
 * accounts and its total the amount leaving the from-account (in that account's
 * currency). The forms never set tbl_bank_transfer.branch (it stays 0), so, like the
 * View Transfers list, only users without a branch see the events.
 */
class BankTransferAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed'];

    public const NOUN = 'Bank transfer';

    public const PARTY_LABEL = 'Accounts';

    public const AUDIT_TABLE = 'tbl_bank_transfer_audit';

    public const DOC_ID_COLUMN = 'bank_transfer_id';

    public const DOC_DATE_COLUMN = 'transfer_date';

    /** Transfers have no reference number: the memo is shown in the list's Reference column. */
    public const DOC_REF_COLUMN = 'memo';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const TOTAL_LABEL = 'Amount';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_bank_transfer')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            [$from, $fromCurrency] = static::account($row->from_bank_account);
            [$to, $toCurrency] = static::account($row->to_bank_account);

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->memo,
                'date' => (string) $row->date,
                'party_name' => $from.' -> '.$to,
                'from_account' => $from,
                'from_currency' => $fromCurrency,
                'total' => $row->amount,
                'currency' => $fromCurrency,
                'exchange_rate' => $row->exchangerate,
                'to_account' => $to,
                'to_currency' => $toCurrency,
                'to_amount' => $row->to_amount,
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Bank transfer audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** @return array{0: string, 1: string} account name and its currency abbreviation */
    protected static function account($accountId): array
    {
        $accountId = (int) $accountId;
        $row = $accountId > 0 ? DB::table('tbl_account')->where('id', $accountId)->first(['name', 'currency']) : null;
        if (! $row) {
            return [$accountId > 0 ? 'Account #'.$accountId : '', ''];
        }

        return [trim((string) $row->name), (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? '')];
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'From account', 'key' => 'from_account', 'type' => 'text'],
            ['label' => 'From currency', 'key' => 'from_currency', 'type' => 'text'],
            ['label' => 'Amount', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'To account', 'key' => 'to_account', 'type' => 'text'],
            ['label' => 'To currency', 'key' => 'to_currency', 'type' => 'text'],
            ['label' => 'To amount', 'key' => 'to_amount', 'type' => 'amount'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }
}
