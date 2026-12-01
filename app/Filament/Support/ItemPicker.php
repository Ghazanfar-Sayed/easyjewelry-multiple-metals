<?php

namespace App\Filament\Support;

use App\Services\BranchStockPull;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Forms\Components\Select;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Searchable "Item" select for transactional forms — the Filament replacement for the
 * legacy getavailableitems() <select> that mixed barcodes and items in one list.
 *
 * Option values are unambiguous strings (the legacy "id" / "0<id>" / "00<id>" scheme is
 * loosely-equal in PHP and was only telling apart by the label markers):
 *
 *   B<tbl_item_barcode.id>  a stock barcode (legacy value "<id>", label "<barcode>")
 *   I<tbl_item.id>          a barcodeable item code (legacy "0<id>", label ".<code>.") — for
 *                           documents that CREATE barcodes (purchases, openings, returns)
 *   N<tbl_item.id>          a non-barcode item (legacy "00<id>", label "*<code>*")
 *
 * Usage:
 *
 *   ItemPicker::make('pid')
 *       ->getSearchResultsUsing(fn (string $search, Get $get) => ItemPicker::search(
 *           $search,
 *           $get('../../branch'),
 *           ItemPicker::TYPE_DEFAULT,
 *           exclude: ItemPicker::values($get('../../items') ?? []),   // barcodes used in other rows
 *           includeBarcodeIds: [...],                                 // this document's own barcodes (edit pages)
 *       ))
 *       ->afterStateUpdated(function ($state, Get $get, Set $set) {
 *           if (ItemPicker::isDuplicate($get('../../items') ?? [], $state)) { ... }
 *           $info = ItemPicker::describe($state);   // description, purity, gweight, pweight, item_id, barcodeable, taxable, ...
 *       })
 */
class ItemPicker
{
    public const BARCODE = 'B';

    public const ITEM_CODE = 'I';

    public const NONBARCODE = 'N';

    /**
     * PORT-ERA ADDITION: T<tbl_item_barcode.id>, a barcode in stock in ANOTHER branch, offered by
     * Create Invoice (App\Services\BranchStockPull). The line is filled like B<id> and marked by its
     * label; saving the invoice transfers it here first. decode() leaves it out (no other form takes it).
     */
    public const OTHER_BRANCH = 'T';

    /** getavailableitems($branch, 0): available barcodes + non-barcode items. */
    public const TYPE_DEFAULT = 0;

    /** getavailableitems($branch, 1): barcodes + barcodeable item codes + non-barcode items. */
    public const TYPE_WITH_ITEM_CODES = 1;

    /** getavailableitems($branch, 2): barcodes only. */
    public const TYPE_BARCODES_ONLY = 2;

    // ---------------------------------------------------------------- values

    public static function encode(string $kind, int|string $id): string
    {
        return $kind.(int) $id;
    }

    /** @return array{kind: string, id: int}|null */
    public static function decode(mixed $value): ?array
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $value = trim((string) $value);
        if (! preg_match('/^([BIN])(\d+)$/', $value, $m)) {
            return null;
        }

        return ['kind' => $m[1], 'id' => (int) $m[2]];
    }

    public static function kind(mixed $value): ?string
    {
        return self::otherBranchId($value) !== null ? self::OTHER_BRANCH : (self::decode($value)['kind'] ?? null);
    }

    /** The tbl_item_barcode id of a T<id> value (a barcode in another branch), else null. */
    public static function otherBranchId(mixed $value): ?int
    {
        return (is_string($value) && preg_match('/^'.self::OTHER_BRANCH.'(\d+)$/', trim($value), $m)) ? (int) $m[1] : null;
    }

    /**
     * The search's exact barcode in stock in other branches, as T<id> options (BranchStockPull).
     *
     * @param  array<string>  $exclude  T<id> values already on other lines
     * @param  int|null  $metal  only the barcodes of that metal's items (App\Support\DocumentMetal; null = no filter)
     * @return array<string, string>
     */
    public static function searchOtherBranches(string $search, int|string|null $branch, array $exclude = [], ?int $metal = null): array
    {
        $rows = BranchStockPull::elsewhere($search, $branch);
        $allowed = $metal === null || $rows->isEmpty() ? null
            : DocumentMetal::whereLineItems(DB::table('tbl_item_barcode')->whereIn('id', $rows->pluck('id')->all()), $metal)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $results = [];
        foreach ($rows as $row) {
            if ($allowed !== null && ! in_array((int) $row->id, $allowed, true)) {
                continue;
            }
            if (! in_array(self::OTHER_BRANCH.$row->id, $exclude, true)) {
                $results[self::OTHER_BRANCH.$row->id] = BranchStockPull::label($row);
            }
        }

        return $results;
    }

    // ---------------------------------------------------------------- component

    /** The base select; the caller adds getSearchResultsUsing() and afterStateUpdated(). */
    public static function make(string $name = 'pid'): Select
    {
        return Select::make($name)
            ->label('Item')
            ->placeholder('Select Item')
            ->searchable()
            ->searchDebounce(300)
            ->native(false)
            ->live()
            ->getOptionLabelUsing(fn ($value): ?string => self::label($value))
            // list the first matches as soon as the dropdown opens, like the legacy <select>
            // (the caller's getSearchResultsUsing() with an empty search)
            ->options(fn (Select $component): array => $component->getSearchResults(''))
            ->required();
    }

    // ---------------------------------------------------------------- search

    /**
     * Search results for the select (value => label), scoped like getavailableitems():
     * barcodes with gweight != 0, available = 0, layaway = 0, soldtoshopify = 0 in the branch
     * ($branch null/0/"branch" = every branch), then items by type.
     *
     * @param  array<string>  $exclude  encoded values to leave out (already chosen in other rows)
     * @param  array<int>  $includeBarcodeIds  barcodes to offer even though they are no longer
     *                                          available (the ones already on the document being edited)
     * @param  int|null  $metal  the document's one metal (App\Support\DocumentMetal): only that metal's barcodes and
     *                           items; null = a Mixed / not yet chosen document, no further filter
     */
    public static function search(string $search, int|string|null $branch, int $type = self::TYPE_DEFAULT, array $exclude = [], array $includeBarcodeIds = [], int $limit = 50, ?int $metal = null): array
    {
        $search = trim($search);
        $like = '%'.$search.'%';

        $excludedBarcodes = [];
        $excludedItems = [];
        foreach ($exclude as $value) {
            $decoded = self::decode($value);
            if (! $decoded) {
                continue;
            }
            if ($decoded['kind'] === self::BARCODE) {
                $excludedBarcodes[] = $decoded['id'];
            } else {
                $excludedItems[$decoded['kind']][] = $decoded['id'];
            }
        }

        $results = [];

        $includeBarcodeIds = array_values(array_filter(array_map('intval', $includeBarcodeIds)));

        $query = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)
            ->where(function ($q) use ($includeBarcodeIds) {
                $q->where(fn ($q) => $q->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0));
                if ($includeBarcodeIds !== []) {
                    $q->orWhereIn('id', $includeBarcodeIds);
                }
            });
        Legacy::scope($query, 'branch', $branch);
        // added after the port: only the metals the branch trades (App\Support\Metal), plus the
        // barcodes already on the document
        if (($traded = Metal::tradedItemIds($branch)) !== null) {
            $query->where(fn ($q) => $includeBarcodeIds === [] ? $q->whereIn('item_id', $traded) : $q->whereIn('item_id', $traded)->orWhereIn('id', $includeBarcodeIds));
        }
        DocumentMetal::whereLineItems($query, $metal);
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('barcode', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhereIn('item_id', self::itemIdsMatching($like)));
        }
        if ($excludedBarcodes !== []) {
            $query->whereNotIn('id', $excludedBarcodes);
        }

        $rows = $query->orderBy('barcode')->limit($limit)->get(['id', 'barcode', 'description', 'item_id']);
        $codes = self::itemCodes($rows->pluck('item_id'));
        foreach ($rows as $row) {
            $results[self::encode(self::BARCODE, $row->id)] = self::barcodeLabel($row, $codes[$row->item_id] ?? null);
        }

        if ($type === self::TYPE_BARCODES_ONLY) {
            return $results;
        }

        $items = function (int $barcodeable, string $kind) use ($search, $like, $limit, $excludedItems, $branch, $metal) {
            $query = DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', $barcodeable), $branch), $metal);
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('item_code', 'like', $like)->orWhere('description', 'like', $like));
            }
            if (! empty($excludedItems[$kind])) {
                $query->whereNotIn('id', $excludedItems[$kind]);
            }

            return $query->orderBy('item_code')->limit($limit)->get(['id', 'item_code', 'description']);
        };

        if ($type === self::TYPE_WITH_ITEM_CODES) {
            foreach ($items(1, self::ITEM_CODE) as $row) {
                $results[self::encode(self::ITEM_CODE, $row->id)] = self::itemLabel($row, self::ITEM_CODE);
            }
        }

        foreach ($items(2, self::NONBARCODE) as $row) {
            $results[self::encode(self::NONBARCODE, $row->id)] = self::itemLabel($row, self::NONBARCODE);
        }

        return $results;
    }

    /** Label of one option (used for the selected value). */
    public static function label(mixed $value): ?string
    {
        if (($otherId = self::otherBranchId($value)) !== null) {
            $row = DB::table('tbl_item_barcode')->where('id', $otherId)->first(['barcode', 'branch']);

            return $row ? BranchStockPull::label((object) ['barcode' => $row->barcode, 'branchname' => (string) fetchbranchname($row->branch)]) : null;
        }

        $decoded = self::decode($value);
        if (! $decoded) {
            return null;
        }

        if ($decoded['kind'] === self::BARCODE) {
            $row = DB::table('tbl_item_barcode')->where('id', $decoded['id'])->first(['id', 'barcode', 'description', 'item_id']);

            return $row ? self::barcodeLabel($row, self::itemCodes([$row->item_id])[$row->item_id] ?? null) : null;
        }

        $row = DB::table('tbl_item')->where('id', $decoded['id'])->first(['id', 'item_code', 'description']);

        return $row ? self::itemLabel($row, $decoded['kind']) : null;
    }

    /** "000003 — 22KR — 22K Gold Ring": the item code lets a piece be found by typing its code. */
    public static function barcodeLabel(object $row, ?string $itemCode): string
    {
        return implode(' — ', array_filter([trim((string) $row->barcode), trim((string) $itemCode), trim((string) $row->description)], 'strlen'));
    }

    /** Subquery of the tbl_item ids whose item code matches (a barcode search also finds the pieces of a code). */
    public static function itemIdsMatching(string $like): Builder
    {
        return DB::table('tbl_item')->select('id')->where('item_code', 'like', $like);
    }

    /**
     * @param  iterable<int|string>  $itemIds
     * @return array<int, string> item id => item code
     */
    public static function itemCodes(iterable $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', [...$itemIds]))));

        return $ids === [] ? [] : DB::table('tbl_item')->whereIn('id', $ids)->pluck('item_code', 'id')->all();
    }

    /** Legacy markers kept: ".code." = barcodeable item code, "*code*" = non-barcode item. */
    protected static function itemLabel(object $row, string $kind): string
    {
        $code = $kind === self::ITEM_CODE ? '.'.$row->item_code.'.' : '*'.$row->item_code.'*';

        return trim($code.' — '.$row->description);
    }

    // ---------------------------------------------------------------- details

    /**
     * What the legacy JavaScript pulled through ajaxedit (type 8 = barcode row, type 7 = item
     * row) to fill a line after picking: description, purity, quantity, weights, making,
     * item id, barcodeable / taxable flags.
     *
     * @return array{kind: string, item_id: int, item_details_id: ?int, barcodeable: int, taxable: int, item_code: string, barcode: ?string, description: string, purity: float, quantity: ?int, gweight: ?float, pweight: ?float, unitmaking: ?float, location: ?int}|null
     */
    public static function describe(mixed $value): ?array
    {
        $decoded = self::decode($value);
        if (! $decoded) {
            return null;
        }

        if ($decoded['kind'] === self::BARCODE) {
            $barcode = DB::table('tbl_item_barcode')->where('id', $decoded['id'])->first();
            if (! $barcode) {
                return null;
            }
            $item = DB::table('tbl_item')->where('id', $barcode->item_id)->first();

            return [
                'kind' => self::BARCODE,
                'item_id' => (int) $barcode->item_id,
                'item_details_id' => (int) $barcode->id,
                'barcodeable' => 1,
                'taxable' => (int) ($item->taxable ?? 1),
                'item_code' => (string) ($item->item_code ?? ''),
                'barcode' => (string) $barcode->barcode,
                'description' => (string) $barcode->description,
                'purity' => (float) $barcode->purity,
                // the line's karat rate is looked up from this (App\Filament\Support\KaratPricing)
                'karat' => (string) ($item->karat ?? ''),
                'quantity' => 1,
                'gweight' => (float) $barcode->gweight,
                'pweight' => (float) $barcode->pweight,
                'unitmaking' => (float) $barcode->unitmaking,
                'location' => (int) $barcode->location,
            ];
        }

        $item = DB::table('tbl_item')->where('id', $decoded['id'])->first();
        if (! $item) {
            return null;
        }

        $nonBarcode = $decoded['kind'] === self::NONBARCODE;

        return [
            'kind' => $decoded['kind'],
            'item_id' => (int) $item->id,
            // Legacy stored the "00<id>" select value in the int column item_details_id → the item id.
            'item_details_id' => $nonBarcode ? (int) $item->id : null,
            'barcodeable' => $nonBarcode ? 2 : 1,
            'taxable' => (int) $item->taxable,
            'item_code' => (string) $item->item_code,
            'barcode' => null,
            'description' => (string) $item->description,
            'purity' => (float) $item->actual_purity,
            'karat' => (string) $item->karat,
            'quantity' => null,
            'gweight' => null,
            'pweight' => null,
            'unitmaking' => null,
            'location' => null,
        ];
    }

    // ---------------------------------------------------------------- rows

    /**
     * Encoded values present in repeater rows (by default only barcodes: the legacy pages
     * allowed the same non-barcode item on several lines).
     *
     * @param  array<array>  $rows
     * @return array<string>
     */
    public static function values(array $rows, string $field = 'pid', ?string $kind = self::BARCODE): array
    {
        $values = [];
        foreach ($rows as $row) {
            $value = is_array($row) ? ($row[$field] ?? null) : null;
            if (blank($value)) {
                continue;
            }
            if ($kind !== null && self::kind($value) !== $kind) {
                continue;
            }
            $values[] = (string) $value;
        }

        return array_values(array_unique($values));
    }

    /** True when a barcode value appears on more than one row (legacy "Item Already Selected"). */
    public static function isDuplicate(array $rows, mixed $value, string $field = 'pid'): bool
    {
        if (blank($value) || ! in_array(self::kind($value), [self::BARCODE, self::OTHER_BRANCH], true)) {
            return false;
        }

        $count = 0;
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row[$field] ?? '') === (string) $value) {
                $count++;
            }
        }

        return $count > 1;
    }
}
