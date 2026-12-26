<?php

namespace App\Services;

use App\Support\TaxCodeOverride;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Metal purchase (bill) audit log — the invoice audit (InvoiceAuditService)
 * applied to tbl_bill: Added / Edited / Deleted / Printed events in
 * tbl_bill_audit with the same snapshot, diff and summary rules.
 *
 * Bill lines create their barcodes (regenerated on edit), so a line is matched by
 * item + description; payments are the billidpaid / billidpaidvat rows.
 */
class BillAuditService extends InvoiceAuditService
{
    public const NOUN = 'Bill';

    public const PARTY_LABEL = 'Supplier';

    public const AUDIT_TABLE = 'tbl_bill_audit';

    public const DOC_ID_COLUMN = 'bill_id';

    public const DOC_DATE_COLUMN = 'bill_date';

    public const DOC_REF_COLUMN = 'billrefnumber';

    public const HAS_PAYMENTS = true;

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_bill')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $lines = [];
            foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->orderBy('id')->get() as $line) {
                $lines[] = [
                    'item_id' => (int) $line->item_id,
                    'description' => (string) $line->description,
                    'barcode' => '',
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

            $payments = [];
            foreach (DB::table('tbl_transaction_currency')->where('billidpaid', $id)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = static::paymentRow($pay, 'Payment');
            }
            foreach (DB::table('tbl_transaction_currency')->where('billidpaidvat', $id)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = static::paymentRow($pay, 'VAT payment');
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->billrefnumber,
                'date' => (string) $row->date,
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->billtype === 2) ? 'Fix' : 'Unfix',
                'hedge' => ((int) $row->billhedgetype === 1) ? 'Hedge' : 'W/O Hedge',
                'tax' => ((int) $row->billtax === 2) ? 'Tax-Free' : 'Tax',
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
                // App\Support\SupplierCredit: the part of the bill settled from the supplier's credit
                'supplier_credit' => $row->supplier_credit ?? 0,
                'purchaser' => static::userName($row->purchaser),
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => $lines,
                'payments' => $payments,
                'payment_states' => static::linkedPaymentStates($id, ['billidpaid', 'billidpaidvat']),
            ];
        } catch (Throwable $e) {
            Log::error('Bill audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /** The lines of an invoice and the purity difference (snapshots from before it have none: not compared). */
    public static function lineFields(): array
    {
        return [...parent::lineFields(), ['label' => 'Purity difference', 'key' => 'purity_diff', 'type' => 'weight']];
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Supplier', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Hedge', 'key' => 'hedge', 'type' => 'text'],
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
            ['label' => 'Paid by supplier credit', 'key' => 'supplier_credit', 'type' => 'amount'],
            ['label' => 'Purchaser', 'key' => 'purchaser', 'type' => 'text'],
            ['label' => 'Entered by', 'key' => 'creator', 'type' => 'text'],
        ];
    }

    public static function lineIdentity(array $line): string
    {
        return (int) ($line['item_id'] ?? 0).'|'.trim((string) $line['description']);
    }
}
