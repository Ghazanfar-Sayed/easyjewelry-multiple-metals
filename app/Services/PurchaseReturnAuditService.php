<?php

namespace App\Services;

use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Purchase return audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_purchase_return: Added / Edited / Deleted / Printed events in
 * tbl_purchase_return_audit with the same snapshot, diff and summary rules.
 *
 * A purchase return line sends an existing barcode out (item_details_id = the
 * barcode id; for non-barcode items it holds the item id), so lines are matched
 * by item_details_id + description like invoice lines. There are no payments.
 */
class PurchaseReturnAuditService extends InvoiceAuditService
{
    public const NOUN = 'Purchase return';

    public const PARTY_LABEL = 'Supplier';

    public const AUDIT_TABLE = 'tbl_purchase_return_audit';

    public const DOC_ID_COLUMN = 'purchasereturn_id';

    public const DOC_DATE_COLUMN = 'purchasereturn_date';

    public const DOC_REF_COLUMN = 'purchasereturnrefnumber';

    public const HAS_PAYMENTS = false;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_purchase_return')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $lines = [];
            foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->orderBy('id')->get() as $line) {
                $barcode = '';
                if ((int) $line->item_details_id > 0 && (int) DB::table('tbl_item')->where('id', $line->item_id)->value('barcodeable') === 1) {
                    $barcode = (string) (DB::table('tbl_item_barcode')->where('id', $line->item_details_id)->value('barcode') ?? '');
                }
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'item_details_id' => (int) $line->item_details_id,
                    'description' => (string) $line->description,
                    'barcode' => $barcode,
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
                    // grams between the pure weight at the actual and at the standard purity (App\Support\PurityDifference)
                    'purity_diff' => $line->purity_diff,
                    'unit_making' => $line->unitmaking,
                    'total_making' => $line->totalmaking,
                    'subtotal' => $line->subtotal,
                    'vat' => $line->vat,
                    'total' => $line->total,
                    // FTA plan R1.1: the line's tax code, "(override: reason)" when a user chose it
                    'tax_code' => TaxCodeOverride::auditText($line),
                ];
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->purchasereturnrefnumber,
                'original' => ($bill = ReturnNote::bill($row->original_bill_id ?? null)) ? ReturnNote::billNumber($bill) : '',
                'reason' => ReturnNote::reasonText($row),
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->purchasereturntype === 2) ? 'Fix' : 'Unfix',
                'tax' => ((int) $row->purchasereturntax === 2) ? 'Tax-Free' : 'Tax',
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'metal_oz_rate' => $row->metalozrate,
                'metal_g_rate' => $row->metalgrate,
                'metal_exchange_rate' => $row->metalexchangerate,
                'quantity' => $row->totalquantity,
                'gweight' => $row->totalgweight,
                'pweight' => $row->totalpweight,
                'making' => $row->totalmaking,
                'subtotal' => $row->subtotal,
                'vat' => $row->vat,
                'roundoff' => $row->roundoff,
                'total' => $row->total,
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => [],
            ];
        } catch (Throwable $e) {
            Log::error('Purchase return audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** The lines of an invoice and the purity difference (snapshots from before it have none: not compared). */
    public static function lineFields(): array
    {
        return [...parent::lineFields(), ['label' => 'Purity difference', 'key' => 'purity_diff', 'type' => 'weight']];
    }

    /** Same header as a sales return (type, tax, rates, totals, who entered it), with the party as "Supplier" and the original document a bill. */
    public static function headerFields(): array
    {
        return array_map(
            fn (array $f) => match ($f['key']) {
                'party_name' => ['label' => static::PARTY_LABEL] + $f,
                'original' => ['label' => 'Original bill'] + $f,
                default => $f,
            },
            SalesReturnAuditService::headerFields()
        );
    }
}
