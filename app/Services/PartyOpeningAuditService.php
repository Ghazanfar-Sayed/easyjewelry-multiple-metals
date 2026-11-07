<?php

namespace App\Services;

use App\Support\Metal;
use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Party opening balance audit log — the invoice audit (InvoiceAuditService) applied
 * to the opening-balance columns of tbl_party: Edited events in
 * tbl_party_opening_audit with the same snapshot, diff and summary rules.
 *
 * Opening balances are only ever set by editing them (Party Openings modal, the
 * Filament "Opening balances" action, the one-off /updateopening script), so the only
 * action is "Edited". Other party fields (name, contact …) are not part of this log.
 */
class PartyOpeningAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Edited'];

    public const NOUN = 'Party opening';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_party_opening_audit';

    public const DOC_ID_COLUMN = 'party_id';

    /** Opening balances have no date of their own: the column stays NULL. */
    public const DOC_DATE_COLUMN = 'opening_date';

    /** The party's contact number. */
    public const DOC_REF_COLUMN = 'contact_number';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const HAS_DOC_DATE = false;

    public const TOTAL_LABEL = 'Currency opening';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_party')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->contact_number,
                'date' => '',
                'party_name' => trim((string) $row->party_name),
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'total' => $row->currency_opening_balance,
                'currency_type' => static::creditDebit($row->currency_opening_creditdebit),
                'metal_opening' => $row->metal_opening_balance,
                'metal_type' => static::creditDebit($row->metal_opening_creditdebit),
                'metal' => Metal::label($row->metal_opening_metal_type_id ?? null),
                'from' => (int) $row->opening_from_party !== 0 ? Party::nameOf($row->opening_from_party) : '',
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Party opening audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function creditDebit($value): string
    {
        return (int) $value === 1 ? 'Debit' : 'Credit';
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Currency opening balance', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Currency type', 'key' => 'currency_type', 'type' => 'text'],
            ['label' => 'Metal opening balance', 'key' => 'metal_opening', 'type' => 'weight'],
            ['label' => 'Metal type', 'key' => 'metal_type', 'type' => 'text'],
            ['label' => 'Metal', 'key' => 'metal', 'type' => 'text'],
            ['label' => 'From', 'key' => 'from', 'type' => 'text'],
        ];
    }
}
