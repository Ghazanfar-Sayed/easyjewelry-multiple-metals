<?php

namespace App\Services;

use App\Models\Party;
use App\Support\OpeningPricing;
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
                    'metal_value' => $line->metalvalue ?? 0,
                ];
            }

            // the barcoded pieces (in_type 4): a piece corrected on a locked opening shows in the log
            // even when its line did not move (OpeningPieceEditor)
            $pieces = [];
            foreach (DB::table('tbl_item_barcode')->where('in_type', 4)->where('in_ref_id', $id)->orderBy('id')->get() as $piece) {
                $pieces[] = [
                    'barcode' => (string) $piece->barcode,
                    'description' => (string) $piece->description,
                    'purity' => $piece->purity,
                    'gweight' => $piece->gweight,
                    'gweighttag' => $piece->gweighttag,
                    'pweight' => $piece->pweight,
                    'unit_making' => $piece->unitmaking,
                    'remarks' => (string) $piece->remarks,
                ];
            }

            return [
                'id' => (int) $row->id,
                'ref' => '',
                'date' => (string) $row->date,
                'party_name' => mb_substr(implode(', ', array_keys($codes)), 0, 255),
                'from' => (int) $row->from_party !== 0 ? Party::nameOf($row->from_party) : '',
                'quantity' => $row->totalquantity,
                'gweight' => $row->totalgweight,
                'pweight' => $row->totalpweight,
                'making' => $row->totalmaking,
                // Fix / Unfix, Hedge and the rates (App\Support\OpeningPricing)
                'type' => OpeningPricing::TYPES[OpeningPricing::type($row->openingtype ?? null)],
                'hedge' => OpeningPricing::HEDGES[OpeningPricing::hedge($row->openingtype ?? null, $row->openinghedgetype ?? null)],
                'rate_ounce' => $row->metalozrate ?? 0,
                'rate_gram' => $row->metalgrate ?? 0,
                'metal_value' => $row->totalmetalvalue ?? 0,
                'fixings' => implode(', ', DB::table('tbl_fix_metal')->where('opening_id', $id)->orderBy('id')->pluck('id')->map(fn ($f) => '#'.$f)->all()),
                'total' => $row->totalpweight,
                'currency' => '',
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'pieces' => $pieces,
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
            ['label' => 'From', 'key' => 'from', 'type' => 'text'],
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Making', 'key' => 'making', 'type' => 'amount'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Hedge', 'key' => 'hedge', 'type' => 'text'],
            ['label' => 'Rate (Ounce)', 'key' => 'rate_ounce', 'type' => 'amount'],
            ['label' => 'Rate (g)', 'key' => 'rate_gram', 'type' => 'amount'],
            ['label' => 'Metal value', 'key' => 'metal_value', 'type' => 'amount'],
            ['label' => 'Hedge fixings', 'key' => 'fixings', 'type' => 'text'],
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
            ['label' => 'Metal value', 'key' => 'metal_value', 'type' => 'amount'],
        ];
    }

    /** Fields compared on a piece kept by an edit (same barcode number before and after). */
    public static function pieceFields(): array
    {
        return [
            ['label' => 'Description', 'key' => 'description', 'type' => 'text'],
            ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Tag weight', 'key' => 'gweighttag', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
            ['label' => 'Remarks', 'key' => 'remarks', 'type' => 'text'],
        ];
    }

    /**
     * The line / header diff, plus every field of a piece that kept its barcode number. Pieces that
     * came or went are left to the line quantity (the panel's ordinary edit re-numbers them all).
     */
    public static function diff(?array $before, ?array $after): array
    {
        $changes = parent::diff($before, $after);
        if (! $before || ! $after) {
            return $changes;
        }

        $old = [];
        foreach ((array) ($before['pieces'] ?? []) as $piece) {
            $old[(string) $piece['barcode']] = $piece;
        }
        foreach ((array) ($after['pieces'] ?? []) as $piece) {
            $was = $old[(string) $piece['barcode']] ?? null;
            if ($was === null) {
                continue;
            }
            foreach (static::pieceFields() as $field) {
                $a = $was[$field['key']] ?? '';
                $b = $piece[$field['key']] ?? '';
                if (! static::sameValue($a, $b, $field['type'])) {
                    $changes[] = ['field' => 'Piece '.$piece['barcode'].' - '.$field['label'], 'before' => static::displayValue($a, $field['type']), 'after' => static::displayValue($b, $field['type'])];
                }
            }
        }

        return $changes;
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
