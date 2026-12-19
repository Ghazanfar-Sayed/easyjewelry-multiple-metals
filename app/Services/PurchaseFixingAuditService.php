<?php

namespace App\Services;

use App\Support\DocumentMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Purchase Fixing audit log — the metal fixing audit (FixMetalAuditService) applied to
 * tbl_purchase_fixing: Added / Edited / Deleted events in tbl_purchase_fixing_audit with the
 * same snapshot, diff and summary rules. A voucher is a single header row (no lines); its
 * payments (tbl_transaction_currency.purchasefixingidpaid) are logged like a bill's.
 *
 * The "creator" column is not compared: the edit page re-stamps it with the editing user on
 * every save, and the audit row already records who edited.
 */
class PurchaseFixingAuditService extends InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted'];

    public const NOUN = 'Fixing & Premium';

    public const PARTY_LABEL = 'Supplier';

    public const AUDIT_TABLE = 'tbl_purchase_fixing_audit';

    public const DOC_ID_COLUMN = 'purchase_fixing_id';

    public const DOC_DATE_COLUMN = 'fixing_date';

    public const DOC_REF_COLUMN = 'reference_number';

    public const HAS_PAYMENTS = true;

    public const HAS_LINES = false;

    public const TOTAL_LABEL = 'Total';

    public static function captureState($id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_purchase_fixing')->where('id', $id)->first();
            if (! $row) {
                return null;
            }

            $payments = [];
            foreach (DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = static::paymentRow($pay, 'Payment');
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) ($row->reference_number ?? ''),
                'date' => (string) $row->date,
                'reference_date' => (string) ($row->reference_date ?? ''),
                'terms_of_payment' => (string) ($row->terms_of_payment ?? ''),
                'due_date' => (string) ($row->due_date ?? ''),
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->fixing_type === 2) ? 'Hedge' : 'Normal',
                'metal' => DocumentMetal::label($row->metal_type_id),
                'currency' => (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? ''),
                'exchange_rate' => $row->exchangerate,
                'gross_weight' => $row->gross_weight,
                'stone_weight' => $row->stone_weight ?? 0,
                'net_weight' => $row->net_weight ?? $row->gross_weight,
                'pweight' => $row->pure_weight,
                'rate_uom' => (string) $row->rate_uom,
                'rate_currency' => (string) (DB::table('tbl_currency')->where('id', $row->rate_currency)->value('currency_abbreviation') ?? ''),
                'metal_rate' => $row->metal_rate,
                'metal_rate_exch' => $row->metal_rate_exch,
                'premium_uom' => (string) $row->premium_uom,
                'premium_currency' => (string) (DB::table('tbl_currency')->where('id', $row->premium_currency)->value('currency_abbreviation') ?? ''),
                'premium_rate' => $row->premium_rate,
                'premium_exch' => $row->premium_exch,
                'metal_rate_aed' => $row->metal_rate_aed,
                'premium_rate_aed' => $row->premium_rate_aed,
                'stone_rate' => $row->stone_rate ?? 0,
                'metal_value' => $row->metal_value,
                'premium_value' => $row->premium_value,
                'stone_value' => $row->stone_value ?? 0,
                'gross_amount' => $row->gross_amount,
                'rounding' => $row->rounding,
                'discount' => $row->discount,
                'additional_charges' => $row->additional_charges,
                'net_amount' => $row->net_amount,
                'cash_payment' => $row->cash_payment,
                'other_payment' => $row->other_payment,
                'outstanding' => $row->outstanding,
                'total' => $row->total,
                'memo' => (string) ($row->memo ?? ''),
                'creator' => static::userName($row->creator),
                'branch_id' => (int) $row->branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? ''),
                'lines' => [],
                'payments' => $payments,
                'payment_states' => static::linkedPaymentStates($id, ['purchasefixingidpaid']),
            ];
        } catch (Throwable $e) {
            Log::error('Purchase Fixing audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Reference Date', 'key' => 'reference_date', 'type' => 'date'],
            ['label' => 'Supplier', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Fixing Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Terms of Payment', 'key' => 'terms_of_payment', 'type' => 'text'],
            ['label' => 'Due Date', 'key' => 'due_date', 'type' => 'date'],
            ['label' => 'Metal', 'key' => 'metal', 'type' => 'text'],
            ['label' => 'Currency', 'key' => 'currency', 'type' => 'text'],
            ['label' => 'Exchange rate', 'key' => 'exchange_rate', 'type' => 'rate'],
            ['label' => 'Gross weight', 'key' => 'gross_weight', 'type' => 'weight'],
            ['label' => 'Stone weight', 'key' => 'stone_weight', 'type' => 'weight'],
            ['label' => 'Net weight', 'key' => 'net_weight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Rate UOM', 'key' => 'rate_uom', 'type' => 'text'],
            ['label' => 'Rate currency', 'key' => 'rate_currency', 'type' => 'text'],
            ['label' => 'Metal rate', 'key' => 'metal_rate', 'type' => 'rate'],
            ['label' => 'Metal rate exchange', 'key' => 'metal_rate_exch', 'type' => 'rate'],
            ['label' => 'Premium UOM', 'key' => 'premium_uom', 'type' => 'text'],
            ['label' => 'Premium currency', 'key' => 'premium_currency', 'type' => 'text'],
            ['label' => 'Premium rate', 'key' => 'premium_rate', 'type' => 'rate'],
            ['label' => 'Premium exchange', 'key' => 'premium_exch', 'type' => 'rate'],
            ['label' => 'Metal rate (AED/g)', 'key' => 'metal_rate_aed', 'type' => 'rate'],
            ['label' => 'Premium rate (AED/g)', 'key' => 'premium_rate_aed', 'type' => 'rate'],
            ['label' => 'Metal value', 'key' => 'metal_value', 'type' => 'amount'],
            ['label' => 'Premium value', 'key' => 'premium_value', 'type' => 'amount'],
            ['label' => 'Stone rate (AED/g)', 'key' => 'stone_rate', 'type' => 'rate'],
            ['label' => 'Stone value', 'key' => 'stone_value', 'type' => 'amount'],
            ['label' => 'Gross amount', 'key' => 'gross_amount', 'type' => 'amount'],
            ['label' => 'Rounding', 'key' => 'rounding', 'type' => 'amount'],
            ['label' => 'Discount', 'key' => 'discount', 'type' => 'amount'],
            ['label' => 'Additional charges', 'key' => 'additional_charges', 'type' => 'amount'],
            ['label' => 'Net amount', 'key' => 'net_amount', 'type' => 'amount'],
            ['label' => 'Cash payment', 'key' => 'cash_payment', 'type' => 'amount'],
            ['label' => 'Other payment', 'key' => 'other_payment', 'type' => 'amount'],
            ['label' => 'Outstanding', 'key' => 'outstanding', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ];
    }
}
