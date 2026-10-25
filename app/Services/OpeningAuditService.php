<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal opening audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_opening (+ tbl_opening_details): Added / Edited / Deleted events in
 * tbl_opening_audit with the same snapshot, diff and summary rules. Openings have no
 * print page, party, reference number, money or payments.
 *
 * Barcodeable lines create their barcodes (regenerated on every edit), so a line is
 * matched by item + description like a bill line. The list's party column shows the
 * item codes on the opening and its total the total pure weight.
 */
class OpeningAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Metal opening';

    public const PARTY_LABEL = 'Items';

    public const AUDIT_TABLE = 'tbl_opening_audit';

    public const DOC_ID_COLUMN = 'opening_id';

    public const DOC_DATE_COLUMN = 'opening_date';

    /** Openings have no reference number: the column stays empty. */
    public const DOC_REF_COLUMN = 'reference';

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
            $row = DB::table('tbl_opening')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $lines = [];
            $codes = [];
            foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->orderBy('id')->get() as $line) {
                $code = (string) (DB::table('tbl_item')->where('id', $line->item_id)->value('item_code') ?? '');
                if ($code !== '') {
                    $codes[$code] = true;
                }
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'description' => (string) $line->description,
                    'barcode' => $code,
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
                    'unit_making' => $line->unitmaking,
                    'total_making' => $line->totalmaking,
                ];
            }

            return [
                'id' => (int) $row->id,
                'ref' => '',
                'date' => (string) $row->date,
                'party_name' => mb_substr(implode(', ', array_keys($codes)), 0, 255),
                'quantity' => $row->totalquantity,
                'gweight' => $row->totalgweight,
                'pweight' => $row->totalpweight,
                'making' => $row->totalmaking,
                // gold ledger: tbl_opening.cost_per_pure_gram, NULL = the book rate for the date
                'cost_per_pure_gram' => ($row->cost_per_pure_gram ?? null) === null ? 'Book rate' : (string) (float) $row->cost_per_pure_gram,
                'total' => $row->totalpweight,
                'currency' => '',
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Metal opening audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Making', 'key' => 'making', 'type' => 'amount'],
            ['label' => 'Cost per pure gram', 'key' => 'cost_per_pure_gram', 'type' => 'text'], // gold ledger
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    public static function lineFields(): array
    {
        return [
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
            ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
        ];
    }

    /** Barcodes are regenerated on every edit: match lines by item + description. */
    public static function lineIdentity(array $line): string
    {
        return (int) ($line['item_id'] ?? 0).'|'.trim((string) $line['description']);
    }

    public static function lineText(array $line): string
    {
        $acc = static::accuracies();

        return static::lineTitle($line)
            .' | Purity '.trim((string) $line['purity'])
            .' | Qty '.static::formatNumber($line['quantity'], 0)
            .' | G '.static::formatNumber($line['gweight'], $acc['weight'])
            .' | P '.static::formatNumber($line['pweight'], $acc['weight'])
            .' | Making '.static::formatNumber($line['total_making'], $acc['amount']);
    }
}
