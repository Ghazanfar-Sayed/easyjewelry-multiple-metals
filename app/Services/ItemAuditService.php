<?php

namespace App\Services;

use App\Support\GoldLedger\ItemMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal item audit log — the invoice audit (InvoiceAuditService) applied to the
 * tbl_item master data: Added / Edited / Deleted events in tbl_item_audit with
 * the same snapshot, diff and summary rules.
 *
 * An item has no date, party, lines, payments or branch: the snapshot is the item
 * row itself, the item code is the reference, the description takes the party
 * column and the actual purity the total column. Items are shared by every
 * branch, so events are stored with branch 0 and every admin sees all of them.
 */
class ItemAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Item';

    public const PARTY_LABEL = 'Description';

    public const AUDIT_TABLE = 'tbl_item_audit';

    public const DOC_ID_COLUMN = 'item_id';

    /** Items have no date: the column stays NULL. */
    public const DOC_DATE_COLUMN = 'item_date';

    public const DOC_REF_COLUMN = 'item_code';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = false;

    public const TOTAL_LABEL = 'Actual purity';

    public const TOTAL_TYPE = 'text'; // purity as stored: the rate accuracy would round 0.875 to 0.88

    public const BRANCH_SCOPED = false;

    public const HAS_DOC_DATE = false;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_item')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->item_code,
                'date' => '',
                'party_name' => (string) $row->description,
                'item_code' => (string) $row->item_code,
                'karat' => (string) $row->karat,
                'metal' => ItemMetal::label((int) ($row->metal ?? ItemMetal::UNCLASSIFIED)), // gold ledger
                'description' => (string) $row->description,
                'category' => (string) fetchitemcategoryname($row->category_id ?? null),
                'standard_purity' => $row->standard_purity,
                'actual_purity' => $row->actual_purity,
                'barcodeable' => ((int) $row->barcodeable === 1) ? 'Barcodeable' : 'Non-Barcodeable',
                'taxable' => ((int) $row->taxable === 1) ? 'Taxable' : 'Non-Taxable',
                'total' => $row->actual_purity,
                'currency' => '',
                'branch_id' => 0,
                'branch_name' => '',
                'lines' => [],
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Item audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Item code', 'key' => 'item_code', 'type' => 'text'],
            ['label' => 'Karat', 'key' => 'karat', 'type' => 'text'],
            ['label' => 'Metal', 'key' => 'metal', 'type' => 'text'], // gold ledger
            ['label' => 'Description', 'key' => 'description', 'type' => 'text'],
            ['label' => 'Category', 'key' => 'category', 'type' => 'text'],
            ['label' => 'Standard purity', 'key' => 'standard_purity', 'type' => 'text'],
            ['label' => 'Actual purity', 'key' => 'actual_purity', 'type' => 'text'],
            ['label' => 'Barcodeable', 'key' => 'barcodeable', 'type' => 'text'],
            ['label' => 'Taxable', 'key' => 'taxable', 'type' => 'text'],
        ];
    }
}
