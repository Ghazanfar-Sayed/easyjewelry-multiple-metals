<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal transaction (metal payment / receipt voucher) audit log — the invoice audit
 * (InvoiceAuditService) applied to tbl_transaction_metal_main: Added / Edited /
 * Deleted / Printed events in tbl_transaction_metal_audit with the same snapshot,
 * diff and summary rules.
 *
 * The lines (tbl_transaction_metal) are non-barcode items re-inserted on every edit,
 * so a line is matched by its item. There are no payments, money or currency: the
 * list's "total" is the voucher's total pure weight.
 */
class TransactionMetalAuditService extends InvoiceAuditService
{
    public const NOUN = 'Metal transaction';

    public const PARTY_LABEL = 'Party';

    public const AUDIT_TABLE = 'tbl_transaction_metal_audit';

    public const DOC_ID_COLUMN = 'transaction_metal_id';

    public const DOC_DATE_COLUMN = 'transaction_date';

    public const DOC_REF_COLUMN = 'transactionrefnumber';

    public const HAS_PAYMENTS = false;

    public const TOTAL_LABEL = 'P.Weight';

    public const TOTAL_TYPE = 'weight';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $qty = 0;
            $gweight = 0;
            $pweight = 0;
            $lines = [];
            foreach (DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->orderBy('id')->get() as $line) {
                $item = DB::table('tbl_item')->where('id', $line->item_id)->first(['item_code', 'description']);
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'description' => $item ? trim($item->item_code.' - '.$item->description, ' -') : 'Item #'.(int) $line->item_id,
                    'barcode' => '',
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
                    // not part of a metal transaction line; kept so the shared invoice diff finds every key
                    'unit_making' => 0,
                    'total_making' => 0,
                    'subtotal' => 0,
                    'vat' => 0,
                    'total' => 0,
                ];
                $qty += (float) $line->quantity;
                $gweight += (float) $line->gweight;
                $pweight += (float) $line->pweight;
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->transactionrefnumber,
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'to_party' => static::partyName($row->to_party),
                'type' => match ((int) $row->type) {
                    1 => 'Pay',
                    2 => 'Receive',
                    default => 'Type #'.(int) $row->type,
                },
                'metal_oz_rate' => $row->metalozrate,
                'metal_g_rate' => $row->metalgrate,
                'metal_exchange_rate' => $row->metalexchangerate,
                'quantity' => $qty,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'total' => $pweight,
                'currency' => '',
                'memo' => (string) $row->memo,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Metal transaction audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Party', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'To party', 'key' => 'to_party', 'type' => 'text'],
            ['label' => 'Gold oz rate', 'key' => 'metal_oz_rate', 'type' => 'rate'],
            ['label' => 'Gold gram rate', 'key' => 'metal_g_rate', 'type' => 'rate'],
            ['label' => 'Metal exchange rate', 'key' => 'metal_exchange_rate', 'type' => 'rate'],
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    /** Lines are re-inserted on every edit: match them by item. */
    public static function lineIdentity(array $line): string
    {
        return (string) (int) ($line['item_id'] ?? 0);
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();

        return static::lineTitle($line)
            .' | Purity '.trim((string) $line['purity'])
            .' | Qty '.static::formatNumber($line['quantity'], 0)
            .' | G '.static::formatNumber($line['gweight'], $acc['weight'])
            .' | P '.static::formatNumber($line['pweight'], $acc['weight']);
    }
}
