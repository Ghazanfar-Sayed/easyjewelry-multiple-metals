<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of includes/invoiceaudit.php — snapshots invoices and records
 * Added / Edited / Deleted / Printed events in tbl_invoice_audit.
 */
class InvoiceAuditService
{
    public static function accuracies(): array
    {
        return [
            'amount' => (int) cfg('amount_accuracy', 2),
            'weight' => (int) cfg('weight_accuracy', 3),
            'rate' => (int) cfg('exchange_rate_accuracy', 4),
        ];
    }

    public static function normNumber($value, int $decimals): string
    {
        return number_format((float) $value, $decimals, '.', '');
    }

    public static function formatNumber($value, int $decimals): string
    {
        return number_format((float) $value, $decimals);
    }

    public static function partyName($partyId): string
    {
        $partyId = (int) $partyId;
        if ($partyId <= 0) {
            return '';
        }
        $row = DB::table('tbl_party')->where('id', $partyId)->first();

        return $row ? trim($row->party_name.' '.$row->contact_number) : 'Party #'.$partyId;
    }

    public static function userName($userId): string
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return 'Unknown';
        }
        $name = DB::table('tbl_user')->where('userid', $userId)->value('username');

        return ($name === null || $name === '') ? 'User #'.$userId : (string) $name;
    }

    public static function paymentMethodName($method): string
    {
        $methods = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire'];

        return $methods[(int) $method] ?? 'Method #'.(int) $method;
    }

    public static function termName($term): string
    {
        return self::paymentMethodName($term);
    }

    public static function captureInvoiceState($invoiceId): ?array
    {
        $invoiceId = (int) $invoiceId;
        if ($invoiceId <= 0) {
            return null;
        }

        try {
            $row = DB::table('tbl_invoice')->where('id', $invoiceId)->first();
            if (! $row) {
                return null;
            }

            $currency = (string) (DB::table('tbl_currency')->where('id', $row->currency)->value('currency_abbreviation') ?? '');
            $branchName = (string) (DB::table('tbl_branch')->where('id', $row->branch)->value('name') ?? '');
            $salesman = self::userName($row->salesman);

            $lines = [];
            foreach (DB::table('tbl_invoice_details')->where('invoice_id', $invoiceId)->orderBy('id')->get() as $line) {
                $barcode = '';
                if ((int) $line->item_details_id > 0) {
                    $barcode = (string) (DB::table('tbl_item_barcode')->where('id', $line->item_details_id)->value('barcode') ?? '');
                }
                $lines[] = [
                    'item_details_id' => (int) $line->item_details_id,
                    'description' => (string) $line->description,
                    'barcode' => $barcode,
                    'purity' => $line->purity,
                    'quantity' => $line->quantity,
                    'gweight' => $line->gweight,
                    'pweight' => $line->pweight,
                    'unit_making' => $line->unitmaking,
                    'total_making' => $line->totalmaking,
                    'subtotal' => $line->subtotal,
                    'vat' => $line->vat,
                    'total' => $line->total,
                ];
            }

            $payments = [];
            foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaid', $invoiceId)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = self::paymentRow($pay, 'Payment');
            }
            foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $invoiceId)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = self::paymentRow($pay, 'VAT payment');
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->invoicerefnumber,
                'date' => (string) $row->date,
                'party_name' => self::partyName($row->party),
                'type' => ((int) $row->invoicetype === 2) ? 'Fix' : 'Unfix',
                'hedge' => ((int) $row->invoicehedgetype === 1) ? 'Hedge' : 'W/O Hedge',
                'tax' => ((int) $row->invoicetax === 1) ? 'Tax' : 'Tax-Free',
                'term' => self::termName($row->invoiceterm),
                'currency' => $currency,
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
                'credit' => $row->credit ?? 0,
                'salesman' => $salesman,
                'memo' => (string) ($row->memo ?? ''),
                'branch_id' => (int) $row->branch,
                'branch_name' => $branchName,
                'lines' => $lines,
                'payments' => $payments,
            ];
        } catch (Throwable $e) {
            Log::error('Invoice audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    public static function paymentRow(object $pay, string $kind): array
    {
        $account = (string) (DB::table('tbl_account')->where('id', $pay->bank_account)->value('name') ?? '');
        if ($account === '') {
            $account = 'Account #'.(int) $pay->bank_account;
        }

        return [
            'kind' => $kind,
            'method_name' => self::paymentMethodName($pay->method),
            'account_name' => $account,
            'amount' => $pay->amount,
        ];
    }

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Reference', 'key' => 'ref', 'type' => 'text'],
            ['label' => 'Customer', 'key' => 'party_name', 'type' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'type' => 'text'],
            ['label' => 'Hedge', 'key' => 'hedge', 'type' => 'text'],
            ['label' => 'Tax', 'key' => 'tax', 'type' => 'text'],
            ['label' => 'Term', 'key' => 'term', 'type' => 'text'],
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
            ['label' => 'Credit', 'key' => 'credit', 'type' => 'amount'],
            ['label' => 'Salesman', 'key' => 'salesman', 'type' => 'text'],
            ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ];
    }

    public static function displayValue($value, string $type): string
    {
        $acc = self::accuracies();

        if ($type === 'date') {
            $ts = strtotime((string) $value);

            return $ts ? date('d/M/Y', $ts) : (string) $value;
        }
        if ($type === 'amount') {
            return self::formatNumber($value, $acc['amount']);
        }
        if ($type === 'weight') {
            return self::formatNumber($value, $acc['weight']);
        }
        if ($type === 'rate') {
            return self::formatNumber($value, $acc['rate']);
        }
        if ($type === 'qty') {
            return self::formatNumber($value, 0);
        }

        return trim((string) $value);
    }

    public static function sameValue($before, $after, string $type): bool
    {
        $acc = self::accuracies();

        return match ($type) {
            'amount' => self::normNumber($before, $acc['amount']) === self::normNumber($after, $acc['amount']),
            'weight' => self::normNumber($before, $acc['weight']) === self::normNumber($after, $acc['weight']),
            'rate' => self::normNumber($before, $acc['rate']) === self::normNumber($after, $acc['rate']),
            'qty' => self::normNumber($before, 0) === self::normNumber($after, 0),
            'date' => date('Y-m-d', (int) strtotime((string) $before)) === date('Y-m-d', (int) strtotime((string) $after)),
            default => trim((string) $before) === trim((string) $after),
        };
    }

    public static function lineIdentity(array $line): string
    {
        return (int) $line['item_details_id'].'|'.trim((string) $line['description']);
    }

    public static function lineTitle(array $line): string
    {
        $title = trim((string) $line['description']);
        if ($title === '') {
            $title = 'Item';
        }
        if (! empty($line['barcode'])) {
            $title .= ' ['.$line['barcode'].']';
        }

        return $title;
    }

    public static function lineText(array $line): string
    {
        $acc = self::accuracies();

        return self::lineTitle($line)
            .' | Qty '.self::formatNumber($line['quantity'], 0)
            .' | G '.self::formatNumber($line['gweight'], $acc['weight'])
            .' | P '.self::formatNumber($line['pweight'], $acc['weight'])
            .' | Making '.self::formatNumber($line['total_making'], $acc['amount'])
            .' | Total '.self::formatNumber($line['total'], $acc['amount']);
    }

    public static function paymentText(array $payment): string
    {
        $acc = self::accuracies();

        return $payment['kind'].': '.$payment['method_name'].' / '.$payment['account_name'].' / '.self::formatNumber($payment['amount'], $acc['amount']);
    }

    public static function paymentIdentity(array $payment): string
    {
        return $payment['kind'].'|'.$payment['method_name'].'|'.$payment['account_name'];
    }

    public static function pairBuckets(array $beforeRows, array $afterRows, callable $identity): array
    {
        $beforeBuckets = [];
        $afterBuckets = [];
        foreach ($beforeRows as $row) {
            $beforeBuckets[$identity($row)][] = $row;
        }
        foreach ($afterRows as $row) {
            $afterBuckets[$identity($row)][] = $row;
        }

        $keys = array_unique(array_merge(array_keys($beforeBuckets), array_keys($afterBuckets)));
        $pairs = [];
        foreach ($keys as $key) {
            $beforeList = $beforeBuckets[$key] ?? [];
            $afterList = $afterBuckets[$key] ?? [];
            $shared = min(count($beforeList), count($afterList));
            for ($i = 0; $i < $shared; $i++) {
                $pairs[] = ['before' => $beforeList[$i], 'after' => $afterList[$i]];
            }
            for ($i = $shared; $i < count($beforeList); $i++) {
                $pairs[] = ['before' => $beforeList[$i], 'after' => null];
            }
            for ($i = $shared; $i < count($afterList); $i++) {
                $pairs[] = ['before' => null, 'after' => $afterList[$i]];
            }
        }

        return $pairs;
    }

    public static function diff(?array $before, ?array $after): array
    {
        $changes = [];
        if (! $before || ! $after) {
            return $changes;
        }

        foreach (self::headerFields() as $field) {
            $old = $before[$field['key']] ?? '';
            $new = $after[$field['key']] ?? '';
            if (! self::sameValue($old, $new, $field['type'])) {
                $changes[] = ['field' => $field['label'], 'before' => self::displayValue($old, $field['type']), 'after' => self::displayValue($new, $field['type'])];
            }
        }

        $lineFields = [
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
            ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
            ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
        ];

        foreach (self::pairBuckets($before['lines'] ?? [], $after['lines'] ?? [], [self::class, 'lineIdentity']) as $pair) {
            if ($pair['before'] === null) {
                $changes[] = ['field' => 'Line added', 'before' => '', 'after' => self::lineText($pair['after'])];
                continue;
            }
            if ($pair['after'] === null) {
                $changes[] = ['field' => 'Line removed', 'before' => self::lineText($pair['before']), 'after' => ''];
                continue;
            }
            $title = self::lineTitle($pair['after']);
            foreach ($lineFields as $field) {
                $old = $pair['before'][$field['key']];
                $new = $pair['after'][$field['key']];
                if (! self::sameValue($old, $new, $field['type'])) {
                    $changes[] = ['field' => $title.' - '.$field['label'], 'before' => self::displayValue($old, $field['type']), 'after' => self::displayValue($new, $field['type'])];
                }
            }
        }

        $acc = self::accuracies();
        foreach (self::pairBuckets($before['payments'] ?? [], $after['payments'] ?? [], [self::class, 'paymentIdentity']) as $pair) {
            if ($pair['before'] === null) {
                $changes[] = ['field' => 'Payment added', 'before' => '', 'after' => self::paymentText($pair['after'])];
                continue;
            }
            if ($pair['after'] === null) {
                $changes[] = ['field' => 'Payment removed', 'before' => self::paymentText($pair['before']), 'after' => ''];
                continue;
            }
            if (! self::sameValue($pair['before']['amount'], $pair['after']['amount'], 'amount')) {
                $changes[] = [
                    'field' => $pair['after']['kind'].' '.$pair['after']['method_name'].' / '.$pair['after']['account_name'],
                    'before' => self::formatNumber($pair['before']['amount'], $acc['amount']),
                    'after' => self::formatNumber($pair['after']['amount'], $acc['amount']),
                ];
            }
        }

        return $changes;
    }

    public static function summaryText(string $action, array $changes): string
    {
        if ($action === 'Added') {
            return 'Invoice added';
        }
        if ($action === 'Deleted') {
            return 'Invoice deleted';
        }
        if ($action === 'Printed') {
            return 'Invoice printed';
        }

        $parts = [];
        foreach ($changes as $change) {
            if ($change['before'] === '') {
                $parts[] = $change['field'].': '.$change['after'];
            } elseif ($change['after'] === '') {
                $removed = str_contains($change['field'], 'removed');
                $parts[] = $removed ? $change['field'].': '.$change['before'] : $change['field'].': '.$change['before'].' -> (blank)';
            } else {
                $parts[] = $change['field'].': '.$change['before'].' -> '.$change['after'];
            }
        }

        return count($parts) === 0 ? 'Invoice edited' : implode('; ', $parts);
    }

    public static function recordInvoiceAudit($invoiceId, string $action, $userId, ?array $before = null): void
    {
        try {
            $invoiceId = (int) $invoiceId;
            $userId = (int) $userId;
            if (! in_array($action, ['Added', 'Edited', 'Deleted', 'Printed'], true) || $invoiceId <= 0) {
                return;
            }

            if ($action === 'Deleted') {
                $state = $before;
                $previous = null;
                $changes = [];
            } else {
                $state = self::captureInvoiceState($invoiceId);
                $previous = $before;
                $changes = [];
                if ($action === 'Edited') {
                    $changes = self::diff($before, $state);
                    if (count($changes) === 0) {
                        return;
                    }
                }
            }

            if (! $state) {
                return;
            }

            DB::table('tbl_invoice_audit')->insert([
                'invoice_id' => $invoiceId,
                'action' => $action,
                'user_id' => $userId,
                'branch' => (int) $state['branch_id'],
                'event_at' => date('Y-m-d H:i:s'),
                'invoice_date' => $state['date'] ?: null,
                'invoicerefnumber' => $state['ref'],
                'party_name' => $state['party_name'],
                'total' => $state['total'],
                'currency_abb' => $state['currency'],
                'summary' => self::summaryText($action, $changes),
                'changes_json' => json_encode($changes),
                'snapshot_json' => json_encode($state),
                'previous_json' => $previous ? json_encode($previous) : null,
            ]);
        } catch (Throwable $e) {
            Log::error('Invoice audit log failed: '.$e->getMessage());
        }
    }
}
