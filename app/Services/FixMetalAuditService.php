<?php

namespace App\Services;

use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal fixing audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_fix_metal: Added / Edited / Deleted events in tbl_fix_metal_audit with the
 * same snapshot, diff and summary rules. A fixing is a single row (no lines, no
 * payments, no print page).
 *
 * Only the fixing pages' own writes are recorded (Fix Metal, Edit Fixing, delete).
 * The rows a fixed invoice / bill writes into tbl_fix_metal are deleted and
 * re-inserted by every save of that document and belong to its own audit log.
 *
 * The "creator" column is not compared: the legacy edit page re-stamps it with the
 * editing user on every save, and the audit row already records who edited.
 */
class FixMetalAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Fixing';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_fix_metal_audit';

    public const DOC_ID_COLUMN = 'fix_metal_id';

    public const DOC_DATE_COLUMN = 'fixing_date';

    public const DOC_REF_COLUMN = 'fixingrefnumber';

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
            $row = DB::table('tbl_fix_metal')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $linked = '';
            if ((int) $row->invoice_id > 0) {
                $linked = 'Invoice #'.(int) $row->invoice_id;
            } elseif ((int) $row->bill_id > 0) {
                $linked = 'Bill #'.(int) $row->bill_id;
            } elseif ((int) ($row->opening_id ?? 0) > 0) {
                $linked = 'Opening #'.(int) $row->opening_id;
            } elseif ((int) ($row->purchase_fixing_id ?? 0) > 0) {
                // the fixing a Purchase Fixing voucher raises when its Fixing Type is Hedge
                $linked = 'Fixing & Premium #'.(int) $row->purchase_fixing_id;
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->fixingrefnumber,
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->type === 1) ? 'Sell (Metal to Currency)' : 'Buy (Currency to Metal)',
                // a fixing raised from a document follows that document's items (see 'linked')
                'metal' => $linked !== '' ? 'Follows '.$linked : Metal::label($row->metal_type_id ?? null),
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'metal_oz_rate' => $row->metalozrate,
                'metal_g_rate' => $row->metalgrate,
                'metal_exchange_rate' => $row->metalexchangerate,
                'pweight' => $row->pweight,
                'total' => $row->amount,
                'linked' => $linked,
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Fixing audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Metal', 'key' => 'metal', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Gold oz rate', 'key' => 'metal_oz_rate', 'type' => 'rate'],
            ['label' => 'Gold gram rate', 'key' => 'metal_g_rate', 'type' => 'rate'],
            ['label' => 'Metal exchange rate', 'key' => 'metal_exchange_rate', 'type' => 'rate'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Amount', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Linked to', 'key' => 'linked', 'type' => 'text'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ];
    }
}
