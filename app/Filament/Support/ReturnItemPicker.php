<?php

namespace App\Filament\Support;

use App\Support\Legacy;
use App\Support\DocumentMetal;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * Option lists behind the item selects of the return forms.
 *
 * Sales returns (entersalesreturn / editsalesreturn) listed every item
 * (fetchselectoption('tbl_item','id','item_code')) and filled description / purity /
 * taxable / barcodeable through ajaxedit type 7: returned goods become new barcodes.
 *
 * Purchase returns (enterpurchasereturn) used getavailableitems($branch): barcodes in
 * stock (value = barcode id, label = barcode) plus the non-barcodeable items
 * (value = "00<item id>", label = "*item_code*"); a barcode filled the row through
 * ajaxedit type 8, a non-barcode item through ajaxedit type 7. The edit page
 * (getavailableitemseditpurchasereturn) added the document's own barcodes and did
 * not scope the in-stock barcodes by branch, layaway or Shopify.
 */
final class ReturnItemPicker
{
    /** @var array<int, object|null> */
    private static array $items = [];

    /** @var array<int, object|null> */
    private static array $barcodes = [];

    /** @var array<int, array> */
    private static array $partyBalances = [];

    // ---- items --------------------------------------------------------------

    /**
     * @return array<int, string> id => item_code — the items of the metals $branch trades (App\Support\Metal,
     *                             every item for a user who sees all branches) plus the line's own item; $metal (added,
     *                             one metal per return, App\Support\ReturnMetal): only that metal's items (null = no filter)
     */
    public static function itemOptions(int|string|null $branch = null, mixed $current = null, ?int $metal = null): array
    {
        return DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item'), $branch), $metal)
            ->when((int) $current > 0, fn ($q) => $q->orWhere('id', (int) $current))
            ->orderBy('item_code')->pluck('item_code', 'id')->all();
    }

    public static function item(int|string|null $id): ?object
    {
        $id = (int) $id;
        if ($id === 0) {
            return null;
        }

        return self::$items[$id] ??= DB::table('tbl_item')->where('id', $id)->first();
    }

    public static function barcode(int|string|null $id): ?object
    {
        $id = (int) $id;
        if ($id === 0) {
            return null;
        }

        return self::$barcodes[$id] ??= DB::table('tbl_item_barcode')->where('id', $id)->first();
    }

    // ---- purchase-return line select (legacy option value encoding) --------

    public static function encodeBarcode(int|string $barcodeId): string
    {
        return (string) (int) $barcodeId;
    }

    public static function encodeNonBarcode(int|string $itemId): string
    {
        return '00'.(int) $itemId;
    }

    /**
     * Legacy: "00<id>" was a non-barcode item (the JS looked for the *code* label),
     * anything else a barcode id (PHP cast "00123" to 123 for item_details_id).
     *
     * @return array{kind: 'barcode'|'nonbarcode'|null, id: int}
     */
    public static function decode(mixed $value): array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return ['kind' => null, 'id' => 0];
        }
        if (str_starts_with($value, '00')) {
            return ['kind' => 'nonbarcode', 'id' => (int) substr($value, 2)];
        }

        return ['kind' => 'barcode', 'id' => (int) $value];
    }

    /**
     * getavailableitems($branch) (create) / getavailableitemseditpurchasereturn($id) (edit),
     * filtered by the search text, first $limit matches of each group. $metal (added, one metal per return,
     * App\Support\ReturnMetal): only the stock barcodes / non-barcode items of that metal (null = no filter);
     * the return's own barcodes are always listed.
     *
     * @return array<string, string>
     */
    public static function searchAvailable(?string $search, int|string|null $branch, ?int $purchaseReturnId = null, int $limit = 50, ?int $metal = null): array
    {
        $out = [];
        $like = filled($search) ? '%'.$search.'%' : null;

        // a barcode is found by its number, its description or its item code ("22KR" lists the rings)
        $matchBarcode = fn ($q) => $q->where(fn ($q) => $q->where('barcode', 'like', $like)
            ->orWhere('description', 'like', $like)
            ->orWhereIn('item_id', ItemPicker::itemIdsMatching($like)));

        $barcodes = collect();
        if ($purchaseReturnId) {
            // the document's own barcodes come first (legacy listed them before the stock)
            $barcodes = DB::table('tbl_item_barcode')->where('out_type', 6)->where('out_ref_id', $purchaseReturnId)
                ->when($like, $matchBarcode)
                ->orderBy('id')->limit($limit)->get();
        }

        $stock = $purchaseReturnId
            ? DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)
            : LegacyOptions::availableBarcodeQuery($branch);
        if (($traded = Metal::tradedItemIds($branch)) !== null) {
            $stock->whereIn('item_id', $traded);
        }
        DocumentMetal::whereLineItems($stock, $metal);
        $barcodes = $barcodes->concat($stock->when($like, $matchBarcode)->orderBy('id')->limit($limit)->get());

        $codes = ItemPicker::itemCodes($barcodes->pluck('item_id'));
        foreach ($barcodes as $row) {
            $out[self::encodeBarcode($row->id)] = ItemPicker::barcodeLabel($row, $codes[$row->item_id] ?? null);
        }

        $items = DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch), $metal)
            ->when($like, fn ($q) => $q->where(fn ($q) => $q->where('item_code', 'like', $like)->orWhere('description', 'like', $like)))
            ->orderBy('id')->limit($limit)->get();
        foreach ($items as $row) {
            $out[self::encodeNonBarcode($row->id)] = self::nonBarcodeLabel($row);
        }

        return $out;
    }

    public static function optionLabel(mixed $value): ?string
    {
        $decoded = self::decode($value);

        if ($decoded['kind'] === 'barcode') {
            $row = self::barcode($decoded['id']);

            return $row ? ItemPicker::barcodeLabel($row, self::item($row->item_id)?->item_code) : null;
        }
        if ($decoded['kind'] === 'nonbarcode') {
            $row = self::item($decoded['id']);

            return $row ? self::nonBarcodeLabel($row) : null;
        }

        return null;
    }

    /** Legacy marker kept: "*code*" = non-barcode item. */
    private static function nonBarcodeLabel(object $item): string
    {
        return implode(' — ', array_filter(['*'.$item->item_code.'*', trim((string) $item->description)], 'strlen'));
    }

    // ---- parties / misc -----------------------------------------------------

    /** fetchpartbal() cached per request (several placeholders read it). */
    public static function partyBalance(int|string|null $partyId): ?array
    {
        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return null;
        }

        return self::$partyBalances[$partyId] ??= fetchpartbal($partyId);
    }

    /** fetchselectoption('tbl_location', 'id', 'code') behind the "Select Location" (0) entry. */
    public static function locationOptions(): array
    {
        return [0 => 'Select Location'] + DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all();
    }

    /** Branches the user may enter a return for (all when the user's branch is 0). */
    public static function branchOptions(): array
    {
        return Legacy::visibleBranches()->pluck('name', 'id')->all();
    }
}
