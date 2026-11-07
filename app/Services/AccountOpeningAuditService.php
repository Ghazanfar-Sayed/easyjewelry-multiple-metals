<?php

namespace App\Services;

use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Account opening balance audit log — the invoice audit (InvoiceAuditService)
 * applied to the opening-balance columns of tbl_account: Edited events in
 * tbl_account_opening_audit with the same snapshot, diff and summary rules.
 *
 * The opening balance is only ever set by editing it (Account Openings modal, the
 * Filament "Opening balance" action), so the only action is "Edited".
 */
class AccountOpeningAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Edited'];

    public const NOUN = 'Account opening';

    public const PARTY_LABEL = 'Account';

    public const AUDIT_TABLE = 'tbl_account_opening_audit';

    public const DOC_ID_COLUMN = 'account_id';

    /** Opening balances have no date of their own: the column stays NULL. */
    public const DOC_DATE_COLUMN = 'opening_date';

    /** The account type (Assets / Liabilities …). */
    public const DOC_REF_COLUMN = 'account_type';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const HAS_DOC_DATE = false;

    public const TOTAL_LABEL = 'Opening balance';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_account')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            return [
                'id' => (int) $row->id,
                'ref' => function_exists('accounttypename') ? (string) accounttypename($row->type) : '',
                'date' => '',
                'party_name' => trim((string) $row->name),
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'total' => $row->currency_opening_balance,
                'from' => (int) $row->opening_from_party !== 0 ? Party::nameOf($row->opening_from_party) : '',
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Account opening audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Account', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Opening balance', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'From', 'key' => 'from', 'type' => 'text'],
        ];
    }
}
