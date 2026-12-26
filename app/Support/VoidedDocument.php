<?php

namespace App\Support;

use App\Services\Deletion\LegacyDeleter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.6 (F16): a voided invoice, debit note, sales return (tax credit note), bill or purchase
 * return (debit note) — QuickBooks "Void". The document stays under its number, so the sequences the FTA
 * sees have no gap: its stock and payments are undone (App\Services\Deletion\LegacyDeleter::void, the same
 * reversal as Delete), every amount, weight and quantity on the header and its lines is set to zero (the
 * lines keep their descriptions), and it is marked here with the reason, the user and the time. Its number
 * and the document as it was are in the Voided Documents register (VoidRegister) and the audit log.
 *
 * A voided document counts zero everywhere (its amounts are zero; the VAT return and the FTA Audit File
 * leave it out), is left out of the sales and purchase reports (notVoided()), prints and shows "VOID", and
 * cannot be edited, voided again or deleted. Only an administrator deletes one of these documents
 * (canDelete()); everyone else voids it.
 */
class VoidedDocument
{
    /** LegacyDeleter type => [kind, header table, lines table, lines key, noun] */
    public const TYPES = [
        LegacyDeleter::INVOICE => ['invoice', 'tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoice'],
        LegacyDeleter::SALES_RETURN => ['salesreturn', 'tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'sales return'],
        LegacyDeleter::BILL => ['bill', 'tbl_bill', 'tbl_bill_details', 'bill_id', 'bill'],
        LegacyDeleter::PURCHASE_RETURN => ['purchasereturn', 'tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchase return'],
    ];

    /** header columns set to zero (those a table has) */
    public const HEADER_ZERO = [
        'totalquantity', 'totalgweight', 'totalpweight', 'subtotalmaking', 'totalmaking', 'subtotal', 'vat', 'roundoff',
        'total', 'credit', 'import_vat_paid', 'supplier_credit', 'totalstoneweight', 'totalstonevalue',
        'totalpuritydiff', 'totalpuritydiffvalue',
    ];

    /** line columns set to zero (those a table has; the stones: App\Support\Stones, the purity difference: App\Support\PurityDifference) */
    public const LINE_ZERO = ['quantity', 'gweight', 'pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total', 'stone_weight', 'stone_rate', 'stone_value',
        'standard_purity', 'purity_diff', 'purity_diff_value'];

    /**
     * The decision of 2026-11-18: a voided document is left out of the sales and purchase REPORTS (it still
     * shows, with its VOID badge, on its list page, in the register of voided documents, the audit logs and
     * its view / print pages). $alias is the header table (tbl_invoice, tbl_bill, tbl_sales_return,
     * tbl_purchase_return) or its alias in the query; null for an unaliased single-table query.
     *
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function notVoided($query, ?string $alias = null)
    {
        return $query->whereNull(self::column($alias));
    }

    /** The same condition for raw SQL: "t1.voided_at IS NULL" (no bindings). */
    public static function notVoidedSql(?string $alias = null): string
    {
        return self::column($alias).' IS NULL';
    }

    /**
     * For a query that does not join the header (lines, barcodes, movements): leave out the rows whose
     * document is voided. $headerTable is tbl_invoice / tbl_bill / tbl_sales_return / tbl_purchase_return,
     * $refColumn the column holding its id (e.g. "d.invoice_id", "b.out_ref_id").
     * "d.invoice_id NOT IN (SELECT id FROM tbl_invoice WHERE voided_at IS NOT NULL)" (no bindings).
     */
    public static function notVoidedRefSql(string $headerTable, string $refColumn): string
    {
        if (! in_array($headerTable, array_column(self::TYPES, 1), true)) {
            throw new \InvalidArgumentException('Not a voidable document table: '.$headerTable);
        }

        return '('.$refColumn.' IS NULL OR '.$refColumn.' NOT IN (SELECT id FROM '.$headerTable.' WHERE voided_at IS NOT NULL))';
    }

    /**
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function notVoidedRef($query, string $headerTable, string $refColumn)
    {
        return $query->whereRaw(self::notVoidedRefSql($headerTable, $refColumn));
    }

    private static function column(?string $alias): string
    {
        return ($alias !== null && $alias !== '' ? $alias.'.' : '').'voided_at';
    }

    /**
     * The decision of 2026-11-18: a numbered invoice (debit note), sales return, bill or purchase return is
     * deleted by an administrator (role 1) only; everyone else voids it. Other types are not concerned.
     */
    public static function deleteNeedsAdmin(int $type): bool
    {
        return self::voidable($type);
    }

    /** May the signed-in user delete a document of this type? (false: Void only) */
    public static function canDelete(int $type): bool
    {
        return ! self::deleteNeedsAdmin($type) || Legacy::role() === 1;
    }

    public const ADMIN_ONLY_DELETE = 'Only an administrator can delete; use Void';

    /** Can this LegacyDeleter / ajaxdelete type be voided? */
    public static function voidable(int $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /** The LegacyDeleter type of a kind ('invoice', 'bill', ...), or null. */
    public static function typeOf(string $kind): ?int
    {
        foreach (self::TYPES as $type => [$k]) {
            if ($k === $kind) {
                return $type;
            }
        }

        return null;
    }

    /** The voided row of a document ({voided_at, voided_by, void_reason, username}), or null when it is not voided. */
    public static function info(string $kind, int|string|null $id): ?object
    {
        $type = self::typeOf($kind);
        if ($type === null || (int) $id <= 0) {
            return null;
        }
        $table = self::TYPES[$type][1];

        return DB::table($table.' as h')
            ->leftJoin('tbl_user as u', 'u.userid', '=', 'h.voided_by')
            ->where('h.id', (int) $id)->whereNotNull('h.voided_at')
            ->first(['h.voided_at', 'h.voided_by', 'h.void_reason', 'u.username']);
    }

    public static function isVoided(string $kind, int|string|null $id): bool
    {
        return self::info($kind, $id) !== null;
    }

    /** Is this (Eloquent or query) row voided? */
    public static function rowVoided(mixed $row): bool
    {
        return $row !== null && ! empty(is_array($row) ? ($row['voided_at'] ?? null) : ($row->voided_at ?? null));
    }

    /** Why the document cannot be edited (it is voided), or null. */
    public static function editError(string $kind, int|string|null $id): ?string
    {
        return self::isVoided($kind, $id)
            ? 'This '.self::noun($kind).' is voided: it is kept under its number with every amount at zero and cannot be edited. Enter a new one instead.'
            : null;
    }

    public static function noun(string $kind): string
    {
        $type = self::typeOf($kind);

        return $type === null ? 'document' : self::TYPES[$type][4];
    }

    /** "Voided on 18/11/2026 14:05 by admin: wrong customer". */
    public static function describe(object $info): string
    {
        return 'Voided on '.date('d/m/Y H:i', strtotime((string) $info->voided_at))
            .' by '.(($info->username ?? '') !== '' ? $info->username : 'user #'.(int) $info->voided_by)
            .(trim((string) $info->void_reason) !== '' ? ': '.$info->void_reason : '');
    }

    /**
     * Zero the document's amounts and mark it voided (LegacyDeleter::void, inside its transaction, after
     * the stock and payments were undone). The lines keep their description (a blank one gets the item's
     * name and barcode, since the barcode is released) but nothing else that counts.
     */
    public static function zero(int $type, int $id, int $userId, string $reason): void
    {
        [, $table, $lines, $key] = self::TYPES[$type];

        $columns = array_flip(Schema::getColumnListing($table));
        $header = array_fill_keys(array_values(array_filter(self::HEADER_ZERO, fn ($c) => isset($columns[$c]))), 0);
        if (isset($columns['paid'])) {
            $header['paid'] = 1; // nothing is due on it
        }
        DB::table($table)->where('id', $id)->update($header + [
            'voided_at' => date('Y-m-d H:i:s'),
            'voided_by' => $userId,
            'void_reason' => mb_substr($reason, 0, VoidRegister::MAX_REASON),
        ]);

        $lineColumns = array_flip(Schema::getColumnListing($lines));
        foreach (DB::table($lines)->where($key, $id)->get() as $line) {
            $update = array_fill_keys(array_values(array_filter(self::LINE_ZERO, fn ($c) => isset($lineColumns[$c]))), 0);
            if (trim((string) $line->description) === '') {
                $barcode = isset($line->item_details_id) && (int) $line->item_details_id > 0
                    ? DB::table('tbl_item_barcode')->where('id', (int) $line->item_details_id)->value('barcode') : null;
                $item = DB::table('tbl_item')->where('id', (int) $line->item_id)->value('item_code');
                $update['description'] = mb_substr(trim(implode(' ', array_filter([(string) $item, $barcode ? '('.$barcode.')' : '']))), 0, 255);
            }
            if (isset($lineColumns['item_details_id'])) {
                $update['item_details_id'] = 0; // the barcode is back in stock: no longer this line's
            }
            DB::table($lines)->where('id', $line->id)->update($update);
        }
    }
}
