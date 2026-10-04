<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal exchange audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_exchange_metal: Added / Edited / Deleted events in tbl_exchange_metal_audit
 * with the same snapshot, diff and summary rules. Exchanges have no print page,
 * no reference number, no currency and no payments.
 *
 * A line is either "Out" (type 1: an existing barcode or non-barcode stock leaves)
 * or "In" (type 2: new barcodes are created, regenerated on every edit). Out lines
 * are matched by their barcode like invoice lines, In lines by item + description.
 * The list's "total" is the pure in/out difference (In P.Weight - Out P.Weight).
 */
class ExchangeMetalAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Exchange';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_exchange_metal_audit';

    public const DOC_ID_COLUMN = 'exchange_metal_id';

    public const DOC_DATE_COLUMN = 'exchange_date';

    /** Exchanges have no reference number: the memo is shown in the list's Reference column. */
    public const DOC_REF_COLUMN = 'memo';

    public const HAS_PAYMENTS = false;

    public const TOTAL_LABEL = 'P.Weight difference';

    public const TOTAL_TYPE = 'weight';

    public const TYPE_OUT = 1;

    public const TYPE_IN = 2;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_exchange_metal')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $sums = [self::TYPE_OUT => ['qty' => 0, 'g' => 0, 'p' => 0, 'm' => 0], self::TYPE_IN => ['qty' => 0, 'g' => 0, 'p' => 0, 'm' => 0]];
            $lines = [];
            foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->orderBy('id')->get() as $line) {
                $type = (int) $line->type;
                $barcode = '';
                if ($type === self::TYPE_OUT && (int) $line->item_details_id > 0 && (int) DB::table('tbl_item')->where('id', $line->item_id)->value('barcodeable') === 1) {
                    $barcode = (string) (DB::table('tbl_item_barcode')->where('id', $line->item_details_id)->value('barcode') ?? '');
                }
                $lines[] = [
                    'type' => $type,
                    'direction' => $type === self::TYPE_IN ? 'In' : 'Out',
                    'item_id' => (int) $line->item_id,
                    'item_details_id' => (int) $line->item_details_id,
                    'description' => (string) $line->description,
                    'barcode' => $barcode,
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
                    'unit_making' => $line->unitmaking,
                    'total_making' => $line->totalmaking,
                    // not part of an exchange line; kept so the shared invoice diff finds every key
                    'subtotal' => 0,
                    'vat' => 0,
                    'total' => 0,
                ];
                if (isset($sums[$type])) {
                    $sums[$type]['qty'] += (float) $line->quantity;
                    $sums[$type]['g'] += (float) $line->gweight;
                    $sums[$type]['p'] += (float) $line->pweight;
                    $sums[$type]['m'] += (float) $line->totalmaking;
                }
            }

            $out = $sums[self::TYPE_OUT];
            $in = $sums[self::TYPE_IN];

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->memo,
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'out_quantity' => $out['qty'],
                'out_gweight' => $out['g'],
                'out_pweight' => $out['p'],
                'out_making' => $out['m'],
                'in_quantity' => $in['qty'],
                'in_gweight' => $in['g'],
                'in_pweight' => $in['p'],
                'in_making' => $in['m'],
                'total' => $in['p'] - $out['p'],
                'currency' => '',
                'creator' => static::userName($row->creator),
                'memo' => (string) $row->memo,
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Exchange audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Out quantity', 'key' => 'out_quantity', 'type' => 'qty'],
            ['label' => 'Out gross weight', 'key' => 'out_gweight', 'type' => 'weight'],
            ['label' => 'Out pure weight', 'key' => 'out_pweight', 'type' => 'weight'],
            ['label' => 'Out making', 'key' => 'out_making', 'type' => 'amount'],
            ['label' => 'In quantity', 'key' => 'in_quantity', 'type' => 'qty'],
            ['label' => 'In gross weight', 'key' => 'in_gweight', 'type' => 'weight'],
            ['label' => 'In pure weight', 'key' => 'in_pweight', 'type' => 'weight'],
            ['label' => 'In making', 'key' => 'in_making', 'type' => 'amount'],
            ['label' => 'Pure in/out difference', 'key' => 'total', 'type' => 'weight'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ];
    }

    /** Out lines keep their barcode; In lines get new barcodes on every edit, so only item + description count. */
    public static function lineIdentity(array $line): string
    {
        $type = (int) ($line['type'] ?? 0);
        $detail = $type === self::TYPE_OUT ? (int) ($line['item_details_id'] ?? 0) : 0;

        return $type.'|'.(int) ($line['item_id'] ?? 0).'|'.$detail.'|'.trim((string) $line['description']);
    }

    public static function lineTitle(array $line): string
    {
        return ($line['direction'] ?? 'Out').': '.parent::lineTitle($line);
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();

        return static::lineTitle($line)
            .' | Qty '.static::formatNumber($line['quantity'], 0)
            .' | G '.static::formatNumber($line['gweight'], $acc['weight'])
            .' | P '.static::formatNumber($line['pweight'], $acc['weight'])
            .' | Making '.static::formatNumber($line['total_making'], $acc['amount']);
    }
}
