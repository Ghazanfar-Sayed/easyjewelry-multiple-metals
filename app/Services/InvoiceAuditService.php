<?php

namespace App\Services;

use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\PostingService;
use App\Support\ClosingDate;
use App\Support\TaxCodeOverride;
use App\Support\TaxCodeStamper;
use App\Support\VoidRegister;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of includes/invoiceaudit.php — snapshots invoices and records
 * Added / Edited / Deleted / Printed events in tbl_invoice_audit.
 *
 * Every helper uses late static binding so a subclass (SalesReturnAuditService)
 * can reuse the diff/format rules for another document by overriding the
 * table/column names, captureState(), headerFields() and lineIdentity().
 */
class InvoiceAuditService
{
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed', 'Voided', 'Posted', InboundMatcher::AUDIT_MATCHED, InboundMatcher::AUDIT_UNMATCHED];

    /** Human name of the audited document ("Invoice added", "Invoice #12 history"). */
    public const NOUN = 'Invoice';

    /** Column label for the audit row's party_name (Customer / Supplier). */
    public const PARTY_LABEL = 'Customer';

    public const AUDIT_TABLE = 'tbl_invoice_audit';

    /** Audit-table columns holding the document id / date / reference. */
    public const DOC_ID_COLUMN = 'invoice_id';

    public const DOC_DATE_COLUMN = 'invoice_date';

    public const DOC_REF_COLUMN = 'invoicerefnumber';

    /** Whether snapshots carry a payments list (sales returns have none). */
    public const HAS_PAYMENTS = true;

    /** Whether snapshots carry item lines (a metal transfer is a single item: header only). */
    public const HAS_LINES = true;

    /** The detail pages' lines card: its heading, the first column's header and the empty text. */
    public const LINES_HEADING = 'Items';

    public const LINE_LABEL = 'Item';

    public const NO_LINES_TEXT = 'No items recorded.';

    /** List column showing the audit row's `total` and how it is formatted (amount|weight|qty|rate). */
    public const TOTAL_LABEL = 'Total';

    public const TOTAL_TYPE = 'amount';

    /** Whether a branch user only sees their branch's events (false for shared master data such as items). */
    public const BRANCH_SCOPED = true;

    /** Whether the audited record has its own date (DOC_DATE_COLUMN); items do not. */
    public const HAS_DOC_DATE = true;

    public static function captureState($id): ?array
    {
        return static::captureInvoiceState($id);
    }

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

    /** An invoice's salesman (tbl_salesman, not a user). */
    public static function salesmanName($salesmanId): string
    {
        $salesmanId = (int) $salesmanId;
        if ($salesmanId <= 0) {
            return 'Unknown';
        }

        return fetchsalesmanname($salesmanId) ?? 'Salesman #'.$salesmanId;
    }

    public static function paymentMethodName($method): string
    {
        $methods = [1 => 'Cash', 2 => 'Credit/Debit Card', 3 => 'Zelle', 4 => 'Cheque', 5 => 'Bank Wire', 6 => 'PDC'];

        return $methods[(int) $method] ?? 'Method #'.(int) $method;
    }

    public static function termName($term): string
    {
        return static::paymentMethodName($term);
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
            $salesman = static::salesmanName($row->salesman);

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
                    // FTA plan R1.1: the line's tax code, "(override: reason)" when a user chose it
                    'tax_code' => TaxCodeOverride::auditText($line),
                ];
            }

            $payments = [];
            foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaid', $invoiceId)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = static::paymentRow($pay, 'Payment');
            }
            foreach (DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $invoiceId)->orderBy('id')->get(['method', 'bank_account', 'amount']) as $pay) {
                $payments[] = static::paymentRow($pay, 'VAT payment');
            }

            return [
                'id' => (int) $row->id,
                'ref' => (string) $row->invoicerefnumber,
                'date' => (string) $row->date,
                // FTA plan F6 / R1.3: the date of supply (blank: the invoice date)
                'supply_date' => (string) ($row->supply_date ?? ''),
                'party_name' => static::partyName($row->party),
                'type' => ((int) $row->invoicetype === 2) ? 'Fix' : 'Unfix',
                'hedge' => ((int) $row->invoicehedgetype === 1) ? 'Hedge' : 'W/O Hedge',
                'tax' => ((int) $row->invoicetax === 1) ? 'Tax' : 'Tax-Free',
                'term' => static::termName($row->invoiceterm),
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
                'payment_states' => static::linkedPaymentStates($invoiceId, ['invoiceidpaid', 'invoiceidpaidvat']),
            ];
        } catch (Throwable $e) {
            Log::error('Invoice audit snapshot failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * The payments a document writes for itself (tbl_transaction_currency rows pointing at it
     * through $columns), as currency transaction snapshots. record() logs them in the currency
     * transaction audit too and keeps them out of the document's own snapshot.
     */
    public static function linkedPaymentStates(int $docId, array $columns): array
    {
        $ids = DB::table('tbl_transaction_currency')
            ->where(function ($query) use ($docId, $columns) {
                foreach ($columns as $column) {
                    $query->orWhere($column, $docId);
                }
            })
            ->orderBy('id')
            ->pluck('id');

        $states = [];
        foreach ($ids as $id) {
            if ($state = TransactionCurrencyAuditService::captureState($id)) {
                $states[] = $state;
            }
        }

        return $states;
    }

    /**
     * Currency transaction audit events for the payments of a document event. A document edit
     * deletes and re-inserts its payments under new ids, so they are paired by link + method +
     * account: only a payment that really changed is logged as Edited (on its new id), one that
     * is gone as Deleted, a new one as Added.
     */
    protected static function recordLinkedPayments(string $action, int $userId, array $before, array $after): void
    {
        if ($action === 'Printed' || $action === 'Posted' || in_array($action, [InboundMatcher::AUDIT_MATCHED, InboundMatcher::AUDIT_UNMATCHED], true)) {
            return;
        }

        $identity = fn (array $payment) => $payment['linked'].'|'.$payment['method'].'|'.$payment['account'];

        foreach (static::pairBuckets($before, $after, $identity) as $pair) {
            if ($pair['before'] === null) {
                TransactionCurrencyAuditService::record($pair['after']['id'], 'Added', $userId);
            } elseif ($pair['after'] === null) {
                TransactionCurrencyAuditService::record($pair['before']['id'], 'Deleted', $userId, $pair['before']);
            } else {
                // the re-inserted row is stamped with whoever saved the document — not a payment change
                $pair['before']['creator'] = $pair['after']['creator'];
                TransactionCurrencyAuditService::record($pair['after']['id'], 'Edited', $userId, $pair['before']);
            }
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
            'method_name' => static::paymentMethodName($pay->method),
            'account_name' => $account,
            'amount' => $pay->amount,
        ];
    }

    /** Header fields added after snapshots were first written: not compared against a snapshot without them. */
    protected const NEWER_HEADER_FIELDS = ['supply_date'];

    public static function headerFields(): array
    {
        return [
            ['label' => 'Date', 'key' => 'date', 'type' => 'date'],
            ['label' => 'Date of supply', 'key' => 'supply_date', 'type' => 'date'],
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
        $acc = static::accuracies();

        if ($type === 'date') {
            $ts = strtotime((string) $value);

            return $ts ? date('d/M/Y', $ts) : (string) $value;
        }
        if ($type === 'amount') {
            return static::formatNumber($value, $acc['amount']);
        }
        if ($type === 'weight') {
            return static::formatNumber($value, $acc['weight']);
        }
        if ($type === 'rate') {
            return static::formatNumber($value, $acc['rate']);
        }
        if ($type === 'qty') {
            return static::formatNumber($value, 0);
        }

        return trim((string) $value);
    }

    public static function sameValue($before, $after, string $type): bool
    {
        $acc = static::accuracies();

        return match ($type) {
            'amount' => static::normNumber($before, $acc['amount']) === static::normNumber($after, $acc['amount']),
            'weight' => static::normNumber($before, $acc['weight']) === static::normNumber($after, $acc['weight']),
            'rate' => static::normNumber($before, $acc['rate']) === static::normNumber($after, $acc['rate']),
            'qty' => static::normNumber($before, 0) === static::normNumber($after, 0),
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
        $acc = static::accuracies();

        return static::lineTitle($line)
            .' | Qty '.static::formatNumber($line['quantity'], 0)
            .' | G '.static::formatNumber($line['gweight'], $acc['weight'])
            .' | P '.static::formatNumber($line['pweight'], $acc['weight'])
            .' | Making '.static::formatNumber($line['total_making'], $acc['amount'])
            .' | Total '.static::formatNumber($line['total'], $acc['amount']);
    }

    public static function paymentText(array $payment): string
    {
        $acc = static::accuracies();

        return $payment['kind'].': '.$payment['method_name'].' / '.$payment['account_name'].' / '.static::formatNumber($payment['amount'], $acc['amount']);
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

    /** Fields compared on a matched line pair (the summary text); the detail page's columns are the diff class's LINE_FIELDS. */
    public static function lineFields(): array
    {
        return [
            ['label' => 'Quantity', 'key' => 'quantity', 'type' => 'qty'],
            ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
            ['label' => 'Gross weight', 'key' => 'gweight', 'type' => 'weight'],
            ['label' => 'Pure weight', 'key' => 'pweight', 'type' => 'weight'],
            ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
            ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
            ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
            ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
            ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
            // FTA plan R1.1 (lines saved before it have no tax code in their snapshot: not compared)
            ['label' => 'Tax code', 'key' => 'tax_code', 'type' => 'text'],
        ];
    }

    public static function diff(?array $before, ?array $after): array
    {
        $changes = [];
        if (! $before || ! $after) {
            return $changes;
        }

        foreach (static::headerFields() as $field) {
            if (! array_key_exists($field['key'], $before) && array_key_exists($field['key'], $after) && in_array($field['key'], static::NEWER_HEADER_FIELDS, true)) {
                continue; // a field an older snapshot does not have
            }
            $old = $before[$field['key']] ?? '';
            $new = $after[$field['key']] ?? '';
            if (! static::sameValue($old, $new, $field['type'])) {
                $changes[] = ['field' => $field['label'], 'before' => static::displayValue($old, $field['type']), 'after' => static::displayValue($new, $field['type'])];
            }
        }

        $lineFields = static::lineFields();

        foreach (static::pairBuckets(static::HAS_LINES ? ($before['lines'] ?? []) : [], static::HAS_LINES ? ($after['lines'] ?? []) : [], [static::class, 'lineIdentity']) as $pair) {
            if ($pair['before'] === null) {
                $changes[] = ['field' => 'Line added', 'before' => '', 'after' => static::lineText($pair['after'])];

                continue;
            }
            if ($pair['after'] === null) {
                $changes[] = ['field' => 'Line removed', 'before' => static::lineText($pair['before']), 'after' => ''];

                continue;
            }
            $title = static::lineTitle($pair['after']);
            foreach ($lineFields as $field) {
                if (! array_key_exists($field['key'], $pair['before']) || ! array_key_exists($field['key'], $pair['after'])) {
                    continue; // a field an older snapshot does not have
                }
                $old = $pair['before'][$field['key']];
                $new = $pair['after'][$field['key']];
                if (! static::sameValue($old, $new, $field['type'])) {
                    $changes[] = ['field' => $title.' - '.$field['label'], 'before' => static::displayValue($old, $field['type']), 'after' => static::displayValue($new, $field['type'])];
                }
            }
        }

        $acc = static::accuracies();
        foreach (static::pairBuckets($before['payments'] ?? [], $after['payments'] ?? [], [static::class, 'paymentIdentity']) as $pair) {
            if ($pair['before'] === null) {
                $changes[] = ['field' => 'Payment added', 'before' => '', 'after' => static::paymentText($pair['after'])];

                continue;
            }
            if ($pair['after'] === null) {
                $changes[] = ['field' => 'Payment removed', 'before' => static::paymentText($pair['before']), 'after' => ''];

                continue;
            }
            if (! static::sameValue($pair['before']['amount'], $pair['after']['amount'], 'amount')) {
                $changes[] = [
                    'field' => $pair['after']['kind'].' '.$pair['after']['method_name'].' / '.$pair['after']['account_name'],
                    'before' => static::formatNumber($pair['before']['amount'], $acc['amount']),
                    'after' => static::formatNumber($pair['after']['amount'], $acc['amount']),
                ];
            }
        }

        return $changes;
    }

    public static function summaryText(string $action, array $changes): string
    {
        if ($action === 'Added') {
            return static::NOUN.' added';
        }
        if ($action === 'Deleted') {
            // no reason: a payment or fixing dropped by an edit of its document
            return static::NOUN.' deleted'.(($reason = VoidRegister::reason()) !== null ? ' — reason: '.$reason : '');
        }
        if ($action === 'Printed') {
            return static::NOUN.' printed';
        }
        if ($action === 'Posted') {
            // E-invoicing register: posted, final (App\Services\EInvoice\PostingService)
            return static::NOUN.' posted for e-invoicing'.(($note = PostingService::auditNote()) !== null ? ' — '.$note : '');
        }
        if ($action === InboundMatcher::AUDIT_MATCHED || $action === InboundMatcher::AUDIT_UNMATCHED) {
            // E-invoicing W3: linked to / unlinked from the supplier's received e-invoice (nothing in the document changed)
            return static::NOUN.($action === InboundMatcher::AUDIT_MATCHED ? ' matched to' : ' unmatched from').' the supplier e-invoice'
                .(($note = InboundMatcher::auditNote()) !== null ? ' '.$note : '');
        }
        if ($action === 'Voided') {
            // FTA plan R1.6: kept under its number at zero; the reason is the void register's
            return static::NOUN.' voided'.(($reason = VoidRegister::reason()) !== null ? ': '.$reason : '');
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

        return count($parts) === 0 ? static::NOUN.' edited' : implode('; ', $parts);
    }

    public static function recordInvoiceAudit($invoiceId, string $action, $userId, ?array $before = null): void
    {
        static::record($invoiceId, $action, $userId, $before);
    }

    /** Title of the snapshot panel on the detail pages. */
    public static function snapshotTitle(string $action): string
    {
        return match ($action) {
            'Deleted' => static::NOUN.' at the time it was deleted',
            'Added' => static::NOUN.' when it was added',
            'Printed' => static::NOUN.' when it was printed',
            'Voided' => static::NOUN.' after it was voided',
            'Posted' => static::NOUN.' as it was posted for e-invoicing',
            InboundMatcher::AUDIT_MATCHED => static::NOUN.' when it was matched to the supplier e-invoice',
            InboundMatcher::AUDIT_UNMATCHED => static::NOUN.' when it was unmatched from the supplier e-invoice',
            default => static::NOUN.' after this action',
        };
    }

    /** Closing date (new): an add / edit / delete in a closed period that was unlocked with the closing-date password. */
    protected static function closingDateNote(string $action): string
    {
        return $action !== 'Printed' && ClosingDate::instance()->isUnlocked()
            ? ' — closed period: saved with the closing-date password'
            : '';
    }

    public static function record($docId, string $action, $userId, ?array $before = null): void
    {
        // FTA plan F4: every save of an invoice, return, bill or expense cheque ends here, so the
        // tax code of each line is stamped now (before the snapshot); a no-op for other documents
        TaxCodeStamper::afterAudit(static::class, (int) $docId, $action);
        // FTA plan F16: a deleted invoice / return / bill is kept in the void register with its reason;
        // outside the try below, so a failure rolls the delete back
        VoidRegister::record(static::class, (int) $docId, $action, $before, (int) $userId);
        // FTA plan R1.1: a line override an edit could not keep (TaxCodeOverride::keepExisting())
        $taxCodeNote = $action === 'Edited' ? TaxCodeOverride::droppedNote() : '';

        try {
            $invoiceId = (int) $docId;
            $userId = (int) $userId;
            if (! in_array($action, static::ACTIONS, true) || $invoiceId <= 0) {
                return;
            }

            if ($action === 'Deleted') {
                $state = $before;
                if ($state && VoidRegister::reason() !== null) {
                    $state['delete_reason'] = VoidRegister::reason();
                }
                $previous = null;
                $changes = [];
            } else {
                $state = static::captureState($invoiceId);
                $previous = $before;
                $changes = [];
                if ($action === 'Edited') {
                    $changes = static::diff($before, $state);
                    if (count($changes) === 0) {
                        return;
                    }
                }
            }

            if (! $state) {
                return;
            }

            $paymentsBefore = $action === 'Added' ? [] : ($before['payment_states'] ?? []);
            $paymentsAfter = $action === 'Deleted' ? [] : ($state['payment_states'] ?? []);
            unset($state['payment_states'], $previous['payment_states']);

            DB::table(static::AUDIT_TABLE)->insert([
                static::DOC_ID_COLUMN => $invoiceId,
                'action' => $action,
                'user_id' => $userId,
                'branch' => (int) $state['branch_id'],
                'event_at' => date('Y-m-d H:i:s'),
                static::DOC_DATE_COLUMN => ($state['date'] ?? '') ?: null,
                static::DOC_REF_COLUMN => $state['ref'] ?? null,
                'party_name' => $state['party_name'] ?? null,
                'total' => $state['total'] ?? null,
                'currency_abb' => $state['currency'] ?? null,
                'summary' => static::summaryText($action, $changes).$taxCodeNote.static::closingDateNote($action),
                'changes_json' => json_encode($changes),
                'snapshot_json' => json_encode($state),
                'previous_json' => $previous ? json_encode($previous) : null,
            ]);

            static::recordLinkedPayments($action, $userId, $paymentsBefore, $paymentsAfter);
        } catch (Throwable $e) {
            Log::error(static::NOUN.' audit log failed: '.$e->getMessage());
            // FTA plan F17: a change that cannot be logged is not kept — inside the save's transaction
            // the failure rolls the save back (outside one there is nothing left to undo)
            if (DB::transactionLevel() > 0) {
                throw $e;
            }
        }
    }
}
