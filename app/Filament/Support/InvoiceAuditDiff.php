<?php

namespace App\Filament\Support;

use App\Services\InvoiceAuditService;

/**
 * Turns an audit event (previous + snapshot JSON) into display rows where every
 * changed value is flagged, so the view can bold/colour exactly what changed.
 *
 * Uses the same field definitions and comparison rules as the audit service,
 * so the highlighting always agrees with the stored change list.
 */
class InvoiceAuditDiff
{
    /** @return array{header: array, lines: array, payments: array, twoColumn: bool} */
    public static function build(?array $previous, ?array $snapshot, string $action): array
    {
        $twoColumn = $action === 'Edited' && is_array($previous) && is_array($snapshot);

        return [
            'twoColumn' => $twoColumn,
            'header' => self::headerRows($twoColumn ? $previous : null, $snapshot ?? $previous ?? []),
            'lines' => self::lineRows($twoColumn ? $previous : null, $snapshot ?? $previous ?? [], $twoColumn),
            'payments' => self::paymentRows($twoColumn ? $previous : null, $snapshot ?? $previous ?? [], $twoColumn),
        ];
    }

    /** @return array<int, array{label: string, before: string, after: string, changed: bool}> */
    protected static function headerRows(?array $before, array $after): array
    {
        $rows = [
            ['label' => 'Invoice', 'key' => 'id', 'type' => 'text'],
            ...InvoiceAuditService::headerFields(),
            ['label' => 'Branch', 'key' => 'branch_name', 'type' => 'text'],
        ];

        $out = [];
        foreach ($rows as $field) {
            $old = $before[$field['key']] ?? null;
            $new = $after[$field['key']] ?? null;
            $out[] = [
                'label' => $field['label'],
                'before' => $before === null ? '' : InvoiceAuditService::displayValue($old ?? '', $field['type']),
                'after' => InvoiceAuditService::displayValue($new ?? '', $field['type']),
                'changed' => $before !== null && ! InvoiceAuditService::sameValue($old ?? '', $new ?? '', $field['type']),
            ];
        }

        return $out;
    }

    public const LINE_FIELDS = [
        ['label' => 'Qty', 'key' => 'quantity', 'type' => 'qty'],
        ['label' => 'Purity', 'key' => 'purity', 'type' => 'text'],
        ['label' => 'G.Weight', 'key' => 'gweight', 'type' => 'weight'],
        ['label' => 'P.Weight', 'key' => 'pweight', 'type' => 'weight'],
        ['label' => 'Unit making', 'key' => 'unit_making', 'type' => 'amount'],
        ['label' => 'Making', 'key' => 'total_making', 'type' => 'amount'],
        ['label' => 'Subtotal', 'key' => 'subtotal', 'type' => 'amount'],
        ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
        ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
    ];

    /**
     * @return array<int, array{title: string, status: 'same'|'changed'|'added'|'removed', before: ?array, after: ?array, changed: array<string,bool>}>
     */
    protected static function lineRows(?array $before, array $after, bool $twoColumn): array
    {
        if (! $twoColumn) {
            return array_map(fn (array $line) => [
                'title' => InvoiceAuditService::lineTitle($line),
                'status' => 'same',
                'before' => null,
                'after' => self::formatLine($line),
                'changed' => [],
            ], (array) ($after['lines'] ?? []));
        }

        $pairs = InvoiceAuditService::pairBuckets((array) ($before['lines'] ?? []), (array) ($after['lines'] ?? []), [InvoiceAuditService::class, 'lineIdentity']);

        $out = [];
        foreach ($pairs as $pair) {
            $changed = [];
            $status = 'same';
            if ($pair['before'] === null) {
                $status = 'added';
            } elseif ($pair['after'] === null) {
                $status = 'removed';
            } else {
                foreach (self::LINE_FIELDS as $field) {
                    if (! InvoiceAuditService::sameValue($pair['before'][$field['key']] ?? '', $pair['after'][$field['key']] ?? '', $field['type'])) {
                        $changed[$field['key']] = true;
                        $status = 'changed';
                    }
                }
            }

            $out[] = [
                'title' => InvoiceAuditService::lineTitle($pair['after'] ?? $pair['before']),
                'status' => $status,
                'before' => $pair['before'] === null ? null : self::formatLine($pair['before']),
                'after' => $pair['after'] === null ? null : self::formatLine($pair['after']),
                'changed' => $changed,
            ];
        }

        return $out;
    }

    /** @return array<string, string> key => display value */
    protected static function formatLine(array $line): array
    {
        $out = ['title' => InvoiceAuditService::lineTitle($line)];
        foreach (self::LINE_FIELDS as $field) {
            $out[$field['key']] = InvoiceAuditService::displayValue($line[$field['key']] ?? '', $field['type']);
        }

        return $out;
    }

    /**
     * @return array<int, array{title: string, status: string, before: ?string, after: ?string}>
     */
    protected static function paymentRows(?array $before, array $after, bool $twoColumn): array
    {
        $acc = InvoiceAuditService::accuracies();
        $format = fn (array $p) => InvoiceAuditService::formatNumber($p['amount'] ?? 0, $acc['amount']);
        $title = fn (array $p) => ($p['kind'] ?? 'Payment').': '.($p['method_name'] ?? '').' / '.($p['account_name'] ?? '');

        if (! $twoColumn) {
            return array_map(fn (array $p) => ['title' => $title($p), 'status' => 'same', 'before' => null, 'after' => $format($p)], (array) ($after['payments'] ?? []));
        }

        $pairs = InvoiceAuditService::pairBuckets((array) ($before['payments'] ?? []), (array) ($after['payments'] ?? []), [InvoiceAuditService::class, 'paymentIdentity']);

        $out = [];
        foreach ($pairs as $pair) {
            $status = 'same';
            if ($pair['before'] === null) {
                $status = 'added';
            } elseif ($pair['after'] === null) {
                $status = 'removed';
            } elseif (! InvoiceAuditService::sameValue($pair['before']['amount'] ?? 0, $pair['after']['amount'] ?? 0, 'amount')) {
                $status = 'changed';
            }

            $out[] = [
                'title' => $title($pair['after'] ?? $pair['before']),
                'status' => $status,
                'before' => $pair['before'] === null ? null : $format($pair['before']),
                'after' => $pair['after'] === null ? null : $format($pair['after']),
            ];
        }

        return $out;
    }
}
