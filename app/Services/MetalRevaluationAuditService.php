<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal revaluation audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_metal_revaluation, with the same snapshot, diff and summary rules.
 *
 * Revaluations have no party, no currency and no payments. The reference number takes the
 * invoice's reference slot and the list's "total" is the net making amount difference.
 *
 * Four actions. Added / Edited / Deleted all concern a DRAFT, which moves no stock; "Posted" is
 * the authorised step that actually writes the new weights onto tbl_item_barcode, so it is the
 * event that matters most in this log. A posted revaluation can never be edited or deleted — it
 * is corrected by entering another revaluation — so an Edited or Deleted entry here always refers
 * to a draft that never touched stock.
 *
 * Every line carries both the old and the new value of each figure: once posting overwrites
 * tbl_item_barcode.unitmaking the old making amount is unrecoverable from anywhere else.
 */
class MetalRevaluationAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Posted', 'Deleted'];

    public const NOUN = 'Revaluation';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_metal_revaluation_audit';

    public const DOC_ID_COLUMN = 'revaluation_id';

    public const DOC_DATE_COLUMN = 'revaluation_date';

    public const DOC_REF_COLUMN = 'reference';

    public const HAS_PAYMENTS = false;

    public const HAS_LINES = true;

    public const TOTAL_LABEL = 'Amount difference';

    public const TOTAL_TYPE = 'amount';

    public static function captureState($id): ?array
    {
        $id = (int) $id;

        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_metal_revaluation')->where('id', $id)->first();

            if (! $row) {
                return null;
            }

            $lines = [];

            foreach (DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $id)->orderBy('id')->get() as $line) {
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'item_details_id' => (int) $line->item_details_id,
                    'barcodeable' => (int) $line->barcodeable,
                    'kind' => (int) $line->barcodeable === MetalRevaluationWriter::KIND_BARCODE ? 'Barcode' : 'Non-barcode',
                    'description' => (string) $line->description,
                    'barcode' => (string) $line->barcode,
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    // the shared diff reads these as "the state after this action"
                    'gweight' => $line->new_gweight,
                    'pweight' => $line->new_pweight,
                    'unit_making' => $line->new_unitmaking,
                    'total_making' => $line->new_making,
                    // the revaluation-specific before / after pairs
                    'old_gweight' => $line->old_gweight,
                    'new_gweight' => $line->new_gweight,
                    'old_gweighttag' => $line->old_gweighttag,
                    'new_gweighttag' => $line->new_gweighttag,
                    'old_pweight' => $line->old_pweight,
                    'new_pweight' => $line->new_pweight,
                    'old_unitmaking' => $line->old_unitmaking,
                    'new_unitmaking' => $line->new_unitmaking,
                    'old_making' => $line->old_making,
                    'new_making' => $line->new_making,
                    'weight_difference' => $line->weight_difference,
                    'amount_difference' => $line->amount_difference,
                    'reason' => (string) $line->reason,
                    // not part of a revaluation line; kept so the shared invoice diff finds every key
                    'subtotal' => 0,
                    'vat' => 0,
                    'total' => 0,
                ];
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->reference,
                'date' => (string) $row->date,
                'party_name' => '',
                'status' => (int) $row->status === MetalRevaluationWriter::STATUS_POSTED ? 'Posted' : 'Draft',
                'rows_changed' => (int) $row->line_count,
                'filter' => static::filterText($row),
                'old_gweight' => $row->old_gweight,
                'new_gweight' => $row->new_gweight,
                'old_pweight' => $row->old_pweight,
                'new_pweight' => $row->new_pweight,
                'old_making' => $row->old_making,
                'new_making' => $row->new_making,
                'weight_difference' => $row->weight_difference,
                'total' => $row->amount_difference,
                'currency' => fetchcurrencyabb(1),
                'creator' => static::userName($row->creator),
                'posted_by' => (int) $row->posted_by > 0 ? static::userName($row->posted_by) : '',
                'posted_at' => (string) ($row->posted_at ?? ''),
                'memo' => (string) $row->description,
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Metal revaluation audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** What the grid was loaded with, so a reader knows which slice of stock was looked at. */
    protected static function filterText(object $row): string
    {
        $parts = [];

        if (trim((string) $row->filter_karat) !== '') {
            $parts[] = 'Karat '.$row->filter_karat;
        }

        if ((int) $row->filter_item_id > 0) {
            $code = DB::table('tbl_item')->where('id', $row->filter_item_id)->value('item_code');
            $parts[] = 'Item '.($code ?: '#'.(int) $row->filter_item_id);
        }

        if ((int) $row->filter_location > 0) {
            $code = DB::table('tbl_location')->where('id', $row->filter_location)->value('code');
            $parts[] = 'Location '.($code ?: '#'.(int) $row->filter_location);
        }

        return $parts === [] ? 'All stock in the branch' : implode(', ', $parts);
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Status', 'key' => 'status', 'type' => 'text'],
            ['label' => 'Loaded with', 'key' => 'filter', 'type' => 'text'],
            ['label' => 'Rows changed', 'key' => 'rows_changed', 'type' => 'qty'],
            ['label' => 'Old gross weight', 'key' => 'old_gweight', 'type' => 'weight'],
            ['label' => 'New gross weight', 'key' => 'new_gweight', 'type' => 'weight'],
            ['label' => 'Weight difference', 'key' => 'weight_difference', 'type' => 'weight'],
            ['label' => 'Old pure weight', 'key' => 'old_pweight', 'type' => 'weight'],
            ['label' => 'New pure weight', 'key' => 'new_pweight', 'type' => 'weight'],
            ['label' => 'Old making', 'key' => 'old_making', 'type' => 'amount'],
            ['label' => 'New making', 'key' => 'new_making', 'type' => 'amount'],
            ['label' => 'Amount difference', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
            ['label' => 'Posted by', 'key' => 'posted_by', 'type' => 'text'],
            ['label' => 'Description', 'key' => 'memo', 'type' => 'text'],
        ];
    }

    /**
     * A barcoded line is identified by its piece, which this document never regenerates; a
     * non-barcoded line by its item, since it is an aggregate per item + branch.
     */
    public static function lineIdentity(array $line): string
    {
        $detail = (int) ($line['item_details_id'] ?? 0);

        return $detail > 0
            ? 'B|'.$detail
            : 'N|'.(int) ($line['item_id'] ?? 0);
    }

    public static function snapshotTitle(string $action): string
    {
        return match ($action) {
            'Posted' => static::NOUN.' as it was applied to stock',
            'Deleted' => static::NOUN.' at the time the draft was deleted',
            'Added' => static::NOUN.' when the draft was created',
            default => parent::snapshotTitle($action),
        };
    }

    /** The whole point of this log is the before -> after, so show it on every line. */
    public static function lineText(array $line): string
    {
        $acc = static::accuracies();

        return static::lineTitle($line)
            .' | G '.static::formatNumber($line['old_gweight'], $acc['weight'])
            .' -> '.static::formatNumber($line['new_gweight'], $acc['weight'])
            .' ('.static::signed($line['weight_difference'], $acc['weight']).')'
            .' | Making '.static::formatNumber($line['old_making'], $acc['amount'])
            .' -> '.static::formatNumber($line['new_making'], $acc['amount'])
            .' ('.static::signed($line['amount_difference'], $acc['amount']).')';
    }

    protected static function signed($value, int $decimals): string
    {
        $value = (float) $value;

        return ($value > 0 ? '+' : '').static::formatNumber($value, $decimals);
    }
}
