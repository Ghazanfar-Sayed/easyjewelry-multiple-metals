<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Journal audit log — the invoice audit (InvoiceAuditService) applied to tbl_journal:
 * Added / Edited / Deleted events in tbl_journal_audit with the same snapshot, diff
 * and summary rules. A journal is a single row (no lines, no payments, no print page,
 * no reference number).
 *
 * Each side is an account, or a party when from_party / to_party is 1 (the forms'
 * "P-<id>" options). The list's reference column shows the memo, its party column
 * "from -> to" and its total the amount in the journal's currency.
 */
class JournalAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Journal';

    public const PARTY_LABEL = 'From -> To';

    public const AUDIT_TABLE = 'tbl_journal_audit';

    public const DOC_ID_COLUMN = 'journal_id';

    public const DOC_DATE_COLUMN = 'journal_date';

    /** Journals have no reference number: the memo is shown in the list's Reference column. */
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
            $row = DB::table('tbl_journal')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $from = static::side($row->from_account, $row->from_party);
            $to = static::side($row->to_account, $row->to_party);

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->memo,
                'date' => (string) $row->date,
                'party_name' => $from.' -> '.$to,
                'from' => $from,
                'to' => $to,
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'total' => $row->amount,
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Journal audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** "Party: <name>" when the side is a party, otherwise the account name. */
    protected static function side($id, $isParty): string
    {
        $id = (int) $id;
        if ($id <= 0) {
            return '';
        }
        if ((int) $isParty === 1) {
            return 'Party: '.static::partyName($id);
        }
        $name = DB::table('tbl_account')->where('id', $id)->value('name');

        return $name === null ? 'Account #'.$id : trim((string) $name);
    }

    /** The "Editor" column is not compared: it is re-stamped on every edit and the audit row records who edited. */
    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'From', 'key' => 'from', 'type' => 'text'],
            ['label' => 'To', 'key' => 'to', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Amount', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }
}
