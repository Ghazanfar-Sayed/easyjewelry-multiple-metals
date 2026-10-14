<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Location change audit log — the invoice audit (InvoiceAuditService) applied to
 * one tbl_location_change batch (every barcode moved by one Change Location save,
 * or by one save of a document's barcode items page): Added events in
 * tbl_location_change_audit. Batches are never edited or deleted and have no print.
 *
 * Lines are the moved barcodes with their from / to locations. The list's reference
 * column shows the first barcodes, its party column the "from -> to" locations and
 * its total the gross weight moved. tbl_location_change.barcode holds the barcode
 * row id (like the Location Change History pages read it).
 *
 * Events belong to the branch of the moved barcodes (0 when a batch mixes branches):
 * the Change Location picker only offers the user's own branch.
 */
class LocationChangeAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added'];

    public const NOUN = 'Location change';

    public const PARTY_LABEL = 'Locations';

    public const AUDIT_TABLE = 'tbl_location_change_audit';

    /** The batch number groups the rows of one save. */
    public const DOC_ID_COLUMN = 'batch';

    public const DOC_DATE_COLUMN = 'change_date';

    /** Batches have no reference number: the first barcodes are shown in the list's Reference column. */
    public const DOC_REF_COLUMN = 'barcodes';

    public const HAS_PAYMENTS = false;

    public const TOTAL_LABEL = 'G.Weight';

    public const TOTAL_TYPE = 'weight';

    /** Barcodes listed in the Reference column before "+N more". */
    protected const REF_BARCODES = 5;

    public static function captureState($id): ?array
    {
        $batch = (int) $id;
        if ($batch <= 0) {
            return null;
        }

        try {
            $changes = DB::table('tbl_location_change')->where('batch', $batch)->orderBy('id')->get();
            if ($changes->isEmpty()) {
                return null;
            }

            $barcodes = DB::table('tbl_item_barcode')
                ->whereIn('id', $changes->pluck('barcode')->map(fn ($b) => (int) $b)->unique()->all())
                ->get(['id', 'item_id', 'barcode', 'description', 'purity', 'gweight', 'pweight', 'branch'])
                ->keyBy('id');
            $items = DB::table('tbl_item')->whereIn('id', $barcodes->pluck('item_id')->unique()->all())->pluck('description', 'id');
            $locationCodes = DB::table('tbl_location')->pluck('code', 'id');
            $location = fn ($locationId) => (int) $locationId === 0 ? 'Unspecified' : (string) ($locationCodes[(int) $locationId] ?? 'Location #'.(int) $locationId);

            $lines = [];
            $from = [];
            $to = [];
            $branches = [];
            foreach ($changes as $change) {
                $row = $barcodes[(int) $change->barcode] ?? null;
                $description = trim((string) ($row->description ?? ''));
                $lines[] = [
                    'item_details_id' => (int) $change->barcode,
                    'description' => $description !== '' ? $description : trim((string) ($items[$row->item_id ?? 0] ?? '')),
                    'barcode' => (string) ($row->barcode ?? ''),
                    'from_location' => $location($change->from_location),
                    'to_location' => $location($change->to_location),
                    'purity' => $row->purity ?? 0,
                    'quantity' => 1,
                    'gweight' => $row->gweight ?? 0,
                    'pweight' => $row->pweight ?? 0,
                ];
                $from[$location($change->from_location)] = true;
                $to[$location($change->to_location)] = true;
                if ($row) {
                    $branches[(int) $row->branch] = true;
                }
            }

            $first = $changes->first();
            $barcodeList = array_values(array_filter(array_column($lines, 'barcode'), fn ($b) => $b !== ''));
            $ref = implode(', ', array_slice($barcodeList, 0, static::REF_BARCODES));
            if (count($barcodeList) > static::REF_BARCODES) {
                $ref .= ' +'.(count($barcodeList) - static::REF_BARCODES).' more';
            }
            $branchId = count($branches) === 1 ? (int) array_key_first($branches) : 0;
            $fromText = implode(', ', array_keys($from));
            $toText = implode(', ', array_keys($to));

            return [
                'id' => $batch,
                'ref' => Str::limit($ref, 490),
                'date' => (string) $first->date,
                // list columns are varchar(500); the snapshot keeps the full from / to lists
                'party_name' => Str::limit($fromText.' -> '.$toText, 490),
                'from_location' => $fromText,
                'to_location' => $toText,
                'quantity' => count($lines),
                'gweight' => array_sum(array_map(fn ($l) => (float) $l['gweight'], $lines)),
                'pweight' => array_sum(array_map(fn ($l) => (float) $l['pweight'], $lines)),
                'total' => array_sum(array_map(fn ($l) => (float) $l['gweight'], $lines)),
                'currency' => '',
                'creator' => static::userName($first->creator),
                'branch_id' => $branchId,
                'branch_name' => $branchId > 0 ? (string) (DB::table('tbl_branch')->where('id', $branchId)->value('name') ?? '') : (count($branches) > 1 ? 'Several branches' : ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Location change audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'From', 'key' => 'from_location', 'type' => 'text'],
            ['label' => 'To', 'key' => 'to_location', 'type' => 'text'],
            ['label' => 'Barcodes moved', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Moved by', 'key' => 'creator', 'type' => 'text'],
        ];
    }
}
