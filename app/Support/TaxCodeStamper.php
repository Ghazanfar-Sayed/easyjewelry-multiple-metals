<?php

namespace App\Support;

use App\Services\BillAuditService;
use App\Services\ChequeAuditService;
use App\Services\InvoiceAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the tax code and rate (App\Support\TaxCodeResolver) onto every line of a document when it
 * is saved (FTA plan F4), so the VAT reports, the VAT return and the FTA Audit File read the code
 * the line had then, not today's item or party.
 *
 * Every save of these documents, in both UIs, ends with its audit record (InvoiceAuditService and its
 * subclasses record()), which calls afterAudit(); `php artisan ej:fta:stamp-tax-codes` stamps the
 * lines saved before this existed or by a path that missed it.
 */
class TaxCodeStamper
{
    /** kind => [header table, lines table, line key to the header, tax column, side] */
    public const DOCUMENTS = [
        'invoice' => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetax', TaxCodeResolver::SALE],
        'salesreturn' => ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntax', TaxCodeResolver::SALE],
        'bill' => ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtax', TaxCodeResolver::PURCHASE],
        'purchasereturn' => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntax', TaxCodeResolver::PURCHASE],
        'expense' => ['tbl_expense_main', 'tbl_expense', 'expense_id', 'taxtype', TaxCodeResolver::EXPENSE],
    ];

    /** The audit service of a document => its kind. */
    public const AUDITS = [
        InvoiceAuditService::class => 'invoice',
        SalesReturnAuditService::class => 'salesreturn',
        BillAuditService::class => 'bill',
        PurchaseReturnAuditService::class => 'purchasereturn',
        ChequeAuditService::class => 'expense',
    ];

    /** Called by the audit record of a save: stamps an added or edited document of a known kind. */
    public static function afterAudit(string $auditClass, int $id, string $action): void
    {
        $kind = self::AUDITS[$auditClass] ?? null;
        if ($kind === null || ! in_array($action, ['Added', 'Edited'], true)) {
            return;
        }

        try {
            self::stamp($kind, $id);
        } catch (Throwable $e) {
            // never stops the save; the stamp command fills the line later
            Log::error("Tax code stamp of {$kind} #{$id} failed: ".$e->getMessage());
        }
    }

    /** Stamps every line of one document; returns the number of lines. */
    public static function stamp(string $kind, int $id): int
    {
        [$header, $lines, $key, $taxColumn, $side] = self::DOCUMENTS[$kind];

        $document = DB::table($header)->where('id', $id)->first();
        if ($document === null) {
            return 0;
        }

        return self::stampLines($kind, $document, DB::table($lines)->where($key, $id)->orderBy('id')->get());
    }

    /**
     * Stamps the documents of $kind that have unstamped lines (all of them when $all); returns the
     * number of lines. $from / $to (Y-m-d): only the documents dated in that range (the e-invoicing
     * register stamps the range it shows).
     */
    public static function stampMissing(string $kind, bool $all = false, ?callable $progress = null, ?string $from = null, ?string $to = null): int
    {
        [$header, $lines, $key] = self::DOCUMENTS[$kind];

        $ids = DB::table($lines.' as l')
            ->when(! $all, fn ($q) => $q->whereNull('l.vat_code'))
            ->when($from !== null || $to !== null, fn ($q) => $q->join($header.' as h', 'h.id', '=', 'l.'.$key)
                ->when($from !== null, fn ($d) => $d->where('h.date', '>=', $from))
                ->when($to !== null, fn ($d) => $d->where('h.date', '<=', $to)))
            ->distinct()->orderBy('l.'.$key)->pluck('l.'.$key);

        $count = 0;
        foreach ($ids->chunk(500) as $chunk) {
            $documents = DB::table($header)->whereIn('id', $chunk)->get()->keyBy('id');
            $allLines = DB::table($lines)->whereIn($key, $chunk)->get()->groupBy($key);
            foreach ($documents as $document) {
                $count += self::stampLines($kind, $document, $allLines[$document->id] ?? collect());
            }
            if ($progress) {
                $progress($count);
            }
        }

        return $count;
    }

    /**
     * line id => the tax code the rules give it today (nothing is written): what stamp() stores, and
     * what a print of a line saved before the codes were stamped shows.
     *
     * @param  Collection<int, object>  $rows
     * @return array<int, string>
     */
    public static function codesFor(string $kind, object $document, $rows): array
    {
        [, , , $taxColumn, $side] = self::DOCUMENTS[$kind];
        if ($rows->isEmpty()) {
            return [];
        }

        $party = (int) ($document->party ?? 0) > 0 ? DB::table('tbl_party')->where('id', (int) $document->party)->first() : null;
        $taxable = (int) ($document->{$taxColumn} ?? 1) === 1;
        $date = substr((string) ($document->date ?? date('Y-m-d')), 0, 10);

        $items = [];
        $itemIds = $rows->pluck('item_id')->filter()->unique()->all();
        if ($itemIds !== []) {
            $items = DB::table('tbl_item as i')
                ->leftJoin('tbl_vat_code as vc', 'vc.id', '=', 'i.vat_code_id')
                ->whereIn('i.id', $itemIds)
                ->get(['i.id', 'i.taxable', 'vc.code'])
                ->keyBy('id')
                ->all();
        }

        // FTA plan F7: a credit / debit note keeps the VAT treatment of the invoice / bill it corrects
        $originalCodes = self::originalCodes($kind, $document);

        $codes = [];
        foreach ($rows as $row) {
            $row = (object) $row;
            if (isset($originalCodes[(int) ($row->item_id ?? 0)])) {
                $codes[(int) ($row->id ?? 0)] = $originalCodes[(int) $row->item_id];

                continue;
            }
            $item = $items[(int) ($row->item_id ?? 0)] ?? null;
            $vat = $kind === 'expense' ? (float) ($row->total ?? 0) - (float) ($row->subtotal ?? 0) : (float) ($row->vat ?? 0);
            $codes[(int) ($row->id ?? 0)] = TaxCodeResolver::resolve($side, $taxable, $vat, $item->code ?? null, isset($item->taxable) ? (int) $item->taxable : null, $party, $date);
        }

        return $codes;
    }

    /**
     * item id => the tax code of that item on the original document of a sales return (its original
     * invoice) or a purchase return (its original bill); [] for any other document or none named.
     *
     * @return array<int, string>
     */
    private static function originalCodes(string $kind, object $document): array
    {
        [$originalKind, $column] = match ($kind) {
            'salesreturn' => ['invoice', 'original_invoice_id'],
            'purchasereturn' => ['bill', 'original_bill_id'],
            default => [null, null],
        };
        $originalId = $column ? (int) ($document->{$column} ?? 0) : 0;
        if ($originalId <= 0) {
            return [];
        }

        [$header, $lines, $key] = self::DOCUMENTS[$originalKind];
        $original = DB::table($header)->where('id', $originalId)->first();
        if ($original === null) {
            return [];
        }
        $originalLines = DB::table($lines)->where($key, $originalId)->orderBy('id')->get();
        $computed = $originalLines->contains(fn ($line) => $line->vat_code === null) ? self::codesFor($originalKind, $original, $originalLines) : [];

        $codes = [];
        foreach ($originalLines as $line) {
            // the first line of the item decides (an item sold twice on one invoice has one treatment)
            $codes[(int) $line->item_id] ??= (string) ($line->vat_code ?? $computed[(int) $line->id] ?? '');
        }

        return array_filter($codes, fn ($code) => $code !== '');
    }

    /** @param  Collection<int, object>  $rows */
    private static function stampLines(string $kind, object $document, $rows): int
    {
        // E-invoicing register: a posted document is final — its lines keep the codes they were posted
        // with (the nightly re-stamp, the VAT return's stampMissing and a later audit never change them)
        if (PostedDocument::rowPosted($document)) {
            return 0;
        }

        $lines = self::DOCUMENTS[$kind][1];

        // FTA plan R1.1: a line whose code a user chose (with a reason) keeps it; the rules decide the rest
        $overridden = $rows->filter(fn ($row) => (int) ($row->vat_code_override ?? 0) === 1);
        $ruled = $rows->reject(fn ($row) => (int) ($row->vat_code_override ?? 0) === 1);

        // one update per code and rate
        $groups = [];
        foreach (self::codesFor($kind, $document, $ruled) as $id => $code) {
            $groups[$code][] = $id;
        }

        foreach ($groups as $code => $ids) {
            DB::table($lines)->whereIn('id', $ids)->update(['vat_code' => $code, 'vat_rate' => TaxCodeResolver::rateOf($code)]);
        }

        if ($overridden->isNotEmpty() && $kind !== 'expense') {
            self::settleOverriddenDocument($kind, $document, $rows);
        }

        return $rows->count();
    }

    /**
     * FTA plan R1.1: on a taxable document with an overridden line, the making incl. VAT (totalmaking, the
     * VAT of an unfix document on the VAT registers) is the making plus the VAT on the making of the lines
     * that carry VAT (TaxCodeOverride::totalMaking), not the whole making × (1 + rate).
     *
     * @param  Collection<int, object>  $rows
     */
    private static function settleOverriddenDocument(string $kind, object $document, $rows): void
    {
        [$header, , , $taxColumn] = self::DOCUMENTS[$kind];
        $taxable = (int) ($document->{$taxColumn} ?? 1) === 1;
        $subtotalmaking = (float) ($document->subtotalmaking ?? $rows->sum(fn ($row) => (float) ($row->totalmaking ?? 0)));
        $totalmaking = TaxCodeOverride::totalMaking($rows, $subtotalmaking, $taxable);
        // Unfix + Hedge is taxed like Fix: the making plus the document's whole VAT (App\Support\HedgeFixing)
        if (($hedgeColumn = HedgeFixing::COLUMNS[$kind] ?? null) !== null) {
            $totalmaking = HedgeFixing::totalMaking($document->{$kind.'type'} ?? null, $document->{$hedgeColumn} ?? null, $document->{$taxColumn} ?? 1,
                $subtotalmaking, $totalmaking, $document->total ?? 0, $document->subtotal ?? 0, $document->roundoff ?? 0);
        }

        if (abs($totalmaking - (float) ($document->totalmaking ?? 0)) >= 0.0001) {
            DB::table($header)->where('id', (int) $document->id)->update(['totalmaking' => $totalmaking]);
        }
    }
}
