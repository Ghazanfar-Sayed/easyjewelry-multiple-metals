<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal transfer audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_transfer_metal: Added / Deleted events in tbl_transfer_metal_audit with the
 * same snapshot and summary rules. A transfer is a single row (one item, no lines,
 * no payments) and has no edit form or print page.
 *
 * The list's reference column shows the item code (+ barcode), its party column the
 * "from -> to" branches and its total the gross weight. Events belong to the
 * from-branch, like the View Transfers list.
 */
class TransferMetalAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Deleted'];

    public const NOUN = 'Metal transfer';

    public const PARTY_LABEL = 'Branches';

    public const AUDIT_TABLE = 'tbl_transfer_metal_audit';

    public const DOC_ID_COLUMN = 'transfer_metal_id';

    public const DOC_DATE_COLUMN = 'transfer_date';

    /** Transfers have no reference number: the item code (+ barcode) is shown in the list's Reference column. */
    public const DOC_REF_COLUMN = 'item_ref';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const TOTAL_LABEL = 'G.Weight';

    public const TOTAL_TYPE = 'weight';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_transfer_metal')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $item = DB::table('tbl_item')->where('id', (int) $row->item_id)->first(['item_code', 'description']);
            $itemCode = trim((string) ($item->item_code ?? ''));
            // same lookup as the View Transfers list: type 1 points at the source barcode row
            $barcode = ((int) $row->type === 1)
                ? (string) (DB::table('tbl_item_barcode')->where('id', (int) $row->item_details_id)->value('barcode') ?? '')
                : '';
            $from = static::branchName($row->from_branch);
            $to = static::branchName($row->to_branch);

            return [
                'id' => (int) $row->id,
                'ref' => $barcode !== '' ? $itemCode.' ['.$barcode.']' : $itemCode,
                'date' => (string) $row->date,
                'party_name' => $from.' -> '.$to,
                'type' => ((int) $row->type === 1) ? 'Barcode' : 'Non-barcode',
                'item_code' => $itemCode,
                'description' => trim((string) ($item->description ?? '')),
                'barcode' => $barcode,
                'from_branch' => $from,
                'to_branch' => $to,
                'quantity' => $row->quantity,
                'purity' => $row->purity,
                'gweight' => $row->gweight,
                'pweight' => $row->pweight,
                'total' => $row->gweight,
                'currency' => '',
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->from_branch,
                'branch_name' => $from,
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Metal transfer audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    protected static function branchName($branchId): string
    {
        $branchId = (int) $branchId;
        $name = $branchId > 0 ? DB::table('tbl_branch')->where('id', $branchId)->value('name') : null;

        return ($name === null || $name === '') ? 'Branch #'.$branchId : (string) $name;
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Item code', 'key' => 'item_code', 'type' => 'text'],
            ['label' => 'Description', 'key' => 'description', 'type' => 'text'],
            ['label' => 'Barcode', 'key' => 'barcode', 'type' => 'text'],
            ['label' => 'From', 'key' => 'from_branch', 'type' => 'text'],
            ['label' => 'To', 'key' => 'to_branch', 'type' => 'text'],
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }
}
