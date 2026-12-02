<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ONE metal of a document (new, no legacy file) — first used by the purchase bill
 * (tbl_bill.metal_type_id), written so an invoice or a return can take it over later.
 *
 * Before a bill is entered the user picks the branch, then the metal: the page receives
 * ?branch=X&metal=Y and the item search only offers that metal's items. A value is a metal
 * of the document only when the branch trades it (App\Support\Metal::options($branch));
 * a branch that trades a single metal never asks, that metal is taken.
 *
 * Stored value: a metal id, or NULL for an old document whose lines were of several metals
 * ("Mixed"), which keeps the rules it was entered under (only the branch-traded check).
 * The metal is set when the document is created and never changes on an edit.
 *
 * Classic pages post the chosen metal as the hidden input `billmetal` (self::INPUT_BILL) on a
 * bill, `invoicemetal` (self::INPUT_INVOICE) on a sales invoice (tbl_invoice.metal_type_id),
 * `salesreturnmetal` / `purchasereturnmetal` on a sales / purchase return (App\Support\ReturnMetal);
 * a post without it (an old form) falls back to the branch's only metal, then to the
 * metal of its lines. A sales invoice's barcode lines count with their barcode's item
 * (lineItemIds()), whatever item id the line posted.
 *
 * Like App\Support\Metal it has no state of its own beyond Metal's per-request cache.
 */
final class DocumentMetal
{
    /** The hidden input of the classic bill pages that carries the bill's metal. */
    public const INPUT_BILL = 'billmetal';

    /** The hidden input of the classic sales invoice pages that carries the invoice's metal. */
    public const INPUT_INVOICE = 'invoicemetal';

    /** The hidden input of the classic sales return pages that carries the return's metal (tbl_sales_return.metal_type_id). */
    public const INPUT_SALES_RETURN = 'salesreturnmetal';

    /** The hidden input of the classic purchase return pages that carries the return's metal (tbl_purchase_return.metal_type_id). */
    public const INPUT_PURCHASE_RETURN = 'purchasereturnmetal';

    /** The document words of the messages (the $document argument of forNew() / editError() / foreignMessage() …). */
    public const DOCUMENT_SALES_RETURN = 'sales return';

    public const DOCUMENT_PURCHASE_RETURN = 'purchase return';

    /** The label of a stored NULL: an old document of several metals. */
    public const MIXED = 'Mixed';

    /**
     * The metals a document of $branch may be for: id => name, Gold first (Metal::options();
     * every metal for a user who sees all branches, $branch 0 / null).
     *
     * @return array<int, string>
     */
    public static function choices(int|string|null $branch): array
    {
        return Metal::options($branch);
    }

    /**
     * The metal of a document from a request value: $value when it is a metal $branch trades,
     * otherwise the branch's only metal when it trades exactly one, otherwise null (to be chosen).
     */
    public static function resolve(int|string|null $branch, mixed $value): ?int
    {
        $choices = self::choices($branch);

        if (self::isChoice($value, $choices)) {
            return (int) $value;
        }

        return count($choices) === 1 ? (int) array_key_first($choices) : null;
    }

    /** True while the user still has to pick the metal: $branch trades more than one and $value is none of them. */
    public static function needsChoosing(int|string|null $branch, mixed $value): bool
    {
        return self::resolve($branch, $value) === null;
    }

    /** Whether $value is one of $branch's metals (no Gold fallback for an unknown value, unlike Metal::normalise()). */
    public static function isValid(int|string|null $branch, mixed $value): bool
    {
        return self::isChoice($value, self::choices($branch));
    }

    /** Limit a tbl_item query (or any query with the item's metal column) to one metal; null = no filter. */
    public static function whereItems(Builder $itemQuery, ?int $metal, string $metalColumn = 'metal_type_id'): Builder
    {
        return Metal::whereMetal($itemQuery, $metal, $metalColumn);
    }

    /** Limit rows that carry an item id (barcodes, stock, document lines) to the items of one metal; null = no filter. */
    public static function whereLineItems(Builder $query, ?int $metal, string $itemColumn = 'item_id'): Builder
    {
        return Metal::whereItemMetal($query, $metal, $itemColumn);
    }

    /**
     * The items of a document's lines: $itemIds plus the item of every barcode of $barcodeIds (a sales
     * invoice's barcode lines: the piece's own item decides its metal, whatever item id the line posted).
     *
     * @param  iterable<mixed>  $itemIds
     * @param  iterable<mixed>  $barcodeIds  tbl_item_barcode ids
     * @return list<int>
     */
    public static function lineItemIds(iterable $itemIds, iterable $barcodeIds = []): array
    {
        $ids = self::ids($itemIds);
        $barcodes = self::ids($barcodeIds);

        if ($barcodes !== []) {
            $ids = array_merge($ids, DB::table('tbl_item_barcode')->whereIn('id', $barcodes)->pluck('item_id')->map(fn ($id) => (int) $id)->all());
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * The single metal of some items (an item with no known metal reads as Gold, as Metal::ofItem()):
     * null when there are none or they are of several metals.
     *
     * @param  iterable<mixed>  $itemIds
     */
    public static function ofItems(iterable $itemIds): ?int
    {
        $metals = array_values(array_unique(array_map(fn (int $id) => Metal::ofItem($id), self::ids($itemIds))));

        return count($metals) === 1 ? $metals[0] : null;
    }

    /**
     * The codes of the items that are NOT of $metal — what a document of that metal must refuse.
     * Nothing for a Mixed document ($metal null).
     *
     * @param  iterable<mixed>  $itemIds
     * @return list<string>
     */
    public static function foreignItems(?int $metal, iterable $itemIds): array
    {
        $ids = self::ids($itemIds);

        if ($metal === null || $ids === []) {
            return [];
        }

        return DB::table('tbl_item')->whereIn('id', $ids)->orderBy('item_code')->get(['item_code', 'metal_type_id'])
            ->filter(fn ($row) => Metal::normalise($row->metal_type_id) !== $metal)
            ->map(fn ($row) => (string) $row->item_code)->values()->all();
    }

    /** The message a document shows when foreignItems() is not empty. */
    public static function foreignMessage(int $metal, array $codes, string $document = 'bill'): string
    {
        return 'This '.$document.' is for '.Metal::label($metal).' and cannot take items of another metal: '.implode(', ', $codes).'.';
    }

    /**
     * The metal of a NEW document on save, with the reason it cannot be saved:
     *  1. the posted value, when it is one of the branch's metals (a posted value that is not is refused);
     *  2. otherwise the branch's only metal;
     *  3. otherwise the one metal of its lines (an old form that posts no metal);
     *  4. no lines: Gold when the branch trades it, else its first metal.
     * Lines of several metals, or of a metal other than the one chosen, are refused.
     *
     * @param  iterable<mixed>  $itemIds
     * @return array{0: int|null, 1: string|null} [metal, error message]
     */
    public static function forNew(int|string|null $branch, mixed $posted, iterable $itemIds, string $document = 'bill'): array
    {
        $choices = self::choices($branch);
        $ids = self::ids($itemIds);
        $given = $posted !== null && $posted !== '' && $posted !== '0' && $posted !== 0;

        if ($given && ! self::isChoice($posted, $choices)) {
            return [null, 'This branch does not trade the metal chosen for this '.$document.'. Please choose the metal again.'];
        }

        $metal = self::resolve($branch, $given ? $posted : null) ?? self::ofItems($ids);

        if ($metal === null && $ids === []) {
            $metal = isset($choices[Metal::GOLD]) || $choices === [] ? Metal::GOLD : (int) array_key_first($choices);
        }

        if ($metal === null) {
            return [null, self::severalMessage($ids, $document)];
        }

        if (($codes = self::foreignItems($metal, $ids)) !== []) {
            return [null, self::foreignMessage($metal, $codes, $document)];
        }

        return [$metal, null];
    }

    /**
     * forNew() for the Filament pages: the metal, or a validation error on $field.
     *
     * @param  iterable<mixed>  $itemIds
     *
     * @throws ValidationException
     */
    public static function assertForNew(int|string|null $branch, mixed $posted, iterable $itemIds, string $field = 'data.details', string $document = 'bill'): int
    {
        [$metal, $error] = self::forNew($branch, $posted, $itemIds, $document);

        if ($error !== null) {
            throw ValidationException::withMessages([$field => $error]);
        }

        return $metal;
    }

    /**
     * The check of an EDIT: the lines must be of the document's stored metal. Null when they are,
     * or when the document is Mixed (NULL: today's rules only).
     *
     * @param  iterable<mixed>  $itemIds
     */
    public static function editError(mixed $stored, iterable $itemIds, string $document = 'bill'): ?string
    {
        $metal = self::stored($stored);

        if ($metal === null || ($codes = self::foreignItems($metal, $itemIds)) === []) {
            return null;
        }

        return self::foreignMessage($metal, $codes, $document);
    }

    /**
     * editError() for the Filament pages.
     *
     * @param  iterable<mixed>  $itemIds
     *
     * @throws ValidationException
     */
    public static function assertForEdit(mixed $stored, iterable $itemIds, string $field = 'data.details', string $document = 'bill'): void
    {
        if (($error = self::editError($stored, $itemIds, $document)) !== null) {
            throw ValidationException::withMessages([$field => $error]);
        }
    }

    /** A stored column value as a metal id, or null for Mixed (NULL / empty). */
    public static function stored(mixed $stored): ?int
    {
        return ($stored === null || $stored === '' || (int) $stored === 0) ? null : Metal::normalise($stored);
    }

    /** The label of a stored value: its metal's name, "Mixed" for NULL. */
    public static function label(mixed $stored): string
    {
        $metal = self::stored($stored);

        return $metal === null ? self::MIXED : Metal::label($metal);
    }

    /** @param  list<int>  $ids */
    private static function severalMessage(array $ids, string $document): string
    {
        $byMetal = [];
        foreach (DB::table('tbl_item')->whereIn('id', $ids)->orderBy('item_code')->get(['item_code', 'metal_type_id']) as $row) {
            $byMetal[Metal::label($row->metal_type_id)][] = (string) $row->item_code;
        }

        $parts = [];
        foreach ($byMetal as $name => $codes) {
            $parts[] = $name.' ('.implode(', ', $codes).')';
        }

        return 'A '.$document.' is for one metal, but its items are of '.implode(', ', $parts).'. Enter a separate '.$document.' for each metal.';
    }

    /** @param  array<int, string>  $choices */
    private static function isChoice(mixed $value, array $choices): bool
    {
        return is_numeric($value) && (int) $value == $value && isset($choices[(int) $value]);
    }

    /**
     * @param  iterable<mixed>  $itemIds
     * @return list<int>
     */
    private static function ids(iterable $itemIds): array
    {
        $ids = is_array($itemIds) ? $itemIds : iterator_to_array($itemIds, false);

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }
}
