<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Journal audit log — the invoice audit (InvoiceAuditService) applied to tbl_journal:
 * Added / Edited / Deleted / Printed events in tbl_journal_audit with the same snapshot, diff
 * and summary rules. No payments, no reference number. Printed is recorded by the journal
 * voucher print (/journalprint, /admin/print/journal/{id}).
 *
 * One event per journal ENTRY (App\Services\JournalEntryService): journal_id = the entry key
 * COALESCE(entry_no, id) — the Journal #. captureState() takes any row id of the entry and
 * snapshots the whole entry: the header, its lines (account / party, debit, credit — rebuilt from
 * the rows like JournalEntryService::load()), total = the debit total. A legacy one-row journal
 * snapshots as two lines (its To debited, its From credited).
 *
 * Each side is an account, or a party when from_party / to_party is 1 (the forms'
 * "P-<id>" options). The list's reference column shows the memo, its party column
 * "from -> to" (credited accounts -> debited accounts) and its total the amount in the
 * journal's currency. Events recorded before lines existed have no lines: their From / To
 * header fields still show what they moved.
 */
class JournalAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed'];

    public const NOUN = 'Journal';

    public const PARTY_LABEL = 'From -> To';

    public const AUDIT_TABLE = 'tbl_journal_audit';

    public const DOC_ID_COLUMN = 'journal_id';

    public const DOC_DATE_COLUMN = 'journal_date';

    /** Journals have no reference number: the memo is shown in the list's Reference column. */
    public const DOC_REF_COLUMN = 'memo';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = true;

    public const LINES_HEADING = 'Lines';

    public const LINE_LABEL = 'Account';

    public const NO_LINES_TEXT = 'No lines recorded.';

    public const TOTAL_LABEL = 'Amount';

    /** tbl_journal_audit.party_name is a varchar(600). */
    protected const PARTY_NAME_LENGTH = 600;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $entries = app(JournalEntryService::class);
            $rows = $entries->entryRows($id);
            if ($rows === []) {
                return null;
            }
            $row = $rows[0];

            $lines = [];
            $debits = $credits = [];
            foreach ($entries->linesFromRows($rows) as $line) {
                $label = static::sideName($line['id'], $line['is_party'] ? 1 : 0);
                $lines[] = ['account' => $line['account'], 'label' => $label, 'debit' => $line['debit'], 'credit' => $line['credit']];
                if ($line['debit'] > 0) {
                    $debits[] = $label;
                } else {
                    $credits[] = $label;
                }
            }
            $from = implode(', ', $credits);
            $to = implode(', ', $debits);

            return [
                'id' => (int) ($row->entry_no ?: $row->id),
                'ref' => (string) $row->memo,
                'date' => (string) $row->date,
                'party_name' => mb_substr($from.' -> '.$to, 0, static::PARTY_NAME_LENGTH),
                'from' => $from,
                'to' => $to,
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'total' => round(array_sum(array_column($lines, 'debit')), $entries->accuracy()),
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Journal audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** "Party: <name>" when the side is a party, otherwise the account name. */
    public static function sideName($id, $isParty): string
    {
        $id = (int) $id;
        if ($id <= 0) {
            return '';
        }
        if ((int) $isParty === 1) {
            return 'Party: '.trim(static::partyName($id));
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

    // ---- lines: one per account / party and side ------------------------------------------------

    public static function lineFields(): array
    {
        return [
            ['label' => 'Debit', 'key' => 'debit', 'type' => 'amount'],
            ['label' => 'Credit', 'key' => 'credit', 'type' => 'amount'],
        ];
    }

    /** An account / party is on one side of an entry only, so it identifies its line. */
    public static function lineIdentity(array $line): string
    {
        return (string) ($line['account'] ?? $line['label'] ?? '');
    }

    public static function lineTitle(array $line): string
    {
        $title = trim((string) ($line['label'] ?? ''));

        return $title === '' ? 'Account' : $title;
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();
        $debit = (float) ($line['debit'] ?? 0);

        return static::lineTitle($line).($debit > 0
            ? ' | Debit '.static::formatNumber($debit, $acc['amount'])
            : ' | Credit '.static::formatNumber($line['credit'] ?? 0, $acc['amount']));
    }

    /**
     * When both states carry lines, From / To are only a summary of them: the line changes say it
     * once (an entry edited before lines existed has none, and keeps the From / To change).
     */
    public static function diff(?array $before, ?array $after): array
    {
        $changes = parent::diff($before, $after);
        if (! empty($before['lines']) && ! empty($after['lines'])) {
            $changes = array_values(array_filter($changes, fn ($c) => ! in_array($c['field'], ['From', 'To'], true)));
        }

        return $changes;
    }
}
