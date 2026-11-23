<?php

namespace App\Services;

use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sales return audit log — the invoice audit (InvoiceAuditService) applied to
 * tbl_sales_return: Added / Edited / Deleted / Printed events in
 * tbl_sales_return_audit with the same snapshot, diff and summary rules.
 *
 * Sales returns carry no salesman, term, hedge, credit, memo or payments, and
 * their lines point at an item (the barcodes are regenerated on every edit),
 * so a line is identified by item + description.
 */
class SalesReturnAuditService extends InvoiceAuditService
{
    public const NOUN = 'Sales return';

    public const AUDIT_TABLE = 'tbl_sales_return_audit';

    public const DOC_ID_COLUMN = 'salesreturn_id';

    public const DOC_DATE_COLUMN = 'salesreturn_date';

    public const DOC_REF_COLUMN = 'salesreturnrefnumber';

    public const HAS_PAYMENTS = false;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_sales_return')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $lines = [];
            foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->orderBy('id')->get() as $line) {
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'description' => (string) $line->description,
                    'barcode' => '',
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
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
                'ref' => (string) $row->salesreturnrefnumber,
                'original' => ($invoice = ReturnNote::invoice($row->original_invoice_id ?? null)) ? ReturnNote::invoiceNumber($invoice) : '',
                'reason' => ReturnNote::reasonText($row),
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->salesreturntype === 2) ? 'Fix' : 'Unfix',
                'tax' => ((int) $row->salesreturntax === 2) ? 'Tax-Free' : 'Tax',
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
            Log::error('Sales return audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Original invoice', 'key' => 'original', 'type' => 'text'],
            ['label' => 'Reason', 'key' => 'reason', 'type' => 'text'],
            ['label' => 'Customer', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Tax', 'key' => 'tax', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Gold oz rate', 'key' => 'metal_oz_rate', 'type' => 'rate'],
            ['label' => 'Gold gram rate', 'key' => 'metal_g_rate', 'type' => 'rate'],
            ['label' => 'Metal exchange rate', 'key' => 'metal_exchange_rate', 'type' => 'rate'],
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Making', 'key' => 'making', 'type' => 'amount'],
            ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Round off', 'key' => 'roundoff', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    public static function lineIdentity(array $line): string
    {
        return (int) ($line['item_id'] ?? 0).'|'.trim((string) $line['description']);
    }
}
