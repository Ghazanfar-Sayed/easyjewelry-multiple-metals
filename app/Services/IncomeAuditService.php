<?php

namespace App\Services;

use App\Support\AccountCodes;
use App\Support\IncomeDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Income Debit / Credit audit log — the invoice audit (InvoiceAuditService) applied to the income
 * documents (App\Support\IncomeDocument: tbl_income_main with its tbl_income lines): Added / Edited /
 * Deleted / Printed events in tbl_income_audit with the same snapshot, diff and summary rules.
 *
 * Recorded from IncomeDocument::save() / delete() (every UI passes through them) and from the two print
 * controllers. A line is one income account (memo, amount, VAT code, VAT, total); lines are re-inserted
 * on every edit, so they are matched by account. The Reference column shows the number (INC-n) and the
 * document's own reference.
 */
class IncomeAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed'];

    public const NOUN = 'Income document';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_income_audit';

    public const DOC_ID_COLUMN = 'income_id';

    public const DOC_DATE_COLUMN = 'income_date';

    public const DOC_REF_COLUMN = 'reference';

    public const HAS_PAYMENTS = false;

    public const LINES_HEADING = 'Lines';

    public const LINE_LABEL = 'Account';

    public const NO_LINES_TEXT = 'No lines recorded.';

    /** The compared fields of a line (shared with App\Filament\Support\IncomeAuditDiff). */
    public const LINE_FIELDS = [
        ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ['label' => 'Amount', 'key' => 'subtotal', 'type' => 'amount'],
        ['label' => 'VAT code', 'key' => 'vat_code', 'type' => 'text'],
        ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
        ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
    ];

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = IncomeDocument::find($id);
            if (! $row) {
                return null;
            }

            $lines = [];
            foreach (IncomeDocument::lines($id) as $line) {
                $lines[] = [
                    'account' => (int) $line->account,
                    'description' => static::accountName($line->account),
                    'barcode' => '',
                    'memo' => (string) $line->memo,
                    'subtotal' => $line->subtotal,
                    'vat_code' => (string) $line->vat_code,
                    'vat' => $line->vat,
                    'total' => $line->total,
                ];
            }

            $reference = trim((string) $row->reference);

            return [
                'id' => (int) $row->id,
                'ref' => IncomeDocument::number($row->id).($reference !== '' ? ' · '.$reference : ''),
                'date' => (string) $row->date,
                'direction' => IncomeDocument::label($row->direction),
                'party_name' => static::partyName($row->party),
                'reference' => $reference,
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'subtotal' => $row->subtotal,
                'vat' => $row->vat,
                'total' => $row->total,
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Income audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    protected static function accountName($accountId): string
    {
        $accountId = (int) $accountId;
        if ($accountId <= 0) {
            return '';
        }
        $account = DB::table('tbl_account')->where('id', $accountId)->first(['code', 'name']);

        return $account === null ? 'Account #'.$accountId : trim(AccountCodes::label($account->code ?? null, $account->name));
    }

    /** The "Editor" column is not compared: it is re-stamped on every edit and the audit row records who edited. */
    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Direction', 'key' => 'direction', 'type' => 'text'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Reference', 'key' => 'reference', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    public static function lineFields(): array
    {
        return self::LINE_FIELDS;
    }

    /** Lines are re-inserted on every edit: match them by income account. */
    public static function lineIdentity(array $line): string
    {
        return (string) (int) ($line['account'] ?? 0);
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();
        $memo = trim((string) ($line['memo'] ?? ''));

        return static::lineTitle($line)
            .($memo !== '' ? ' | '.$memo : '')
            .' | Amount '.static::formatNumber($line['subtotal'], $acc['amount'])
            .' | '.(string) ($line['vat_code'] ?? '')
            .' VAT '.static::formatNumber($line['vat'], $acc['amount'])
            .' | Total '.static::formatNumber($line['total'], $acc['amount']);
    }
}
