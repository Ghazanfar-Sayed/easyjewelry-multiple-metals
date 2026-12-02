<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One metal per sales return / purchase return (new, no legacy file): the save rules of
 * tbl_sales_return.metal_type_id / metal_rate and tbl_purchase_return.metal_type_id / metal_rate,
 * shared by the classic return pages (entersalesreturn / 1 / 2, editsalesreturn, enterpurchasereturn,
 * editpurchasereturn) and the panel writers (SalesReturnWriter, PurchaseReturnWriter), as
 * App\Support\ClassicInvoiceInput::metal() and InvoiceSaver do for a sales invoice.
 *
 *  - a NEW return: the posted metal (classic `salesreturnmetal` / `purchasereturnmetal`, panel
 *    `metal_type_id`) when the branch trades it, else the branch's only metal, else the one metal of its
 *    lines (DocumentMetal::forNew()); lines of another metal are refused;
 *  - an EDIT: the stored metal, never changed; lines of another metal refused; a Mixed return (NULL, lines of
 *    several metals from before the rule) keeps today's rules (DocumentMetal::editError());
 *  - the original invoice (sales, original_invoice_id) / bill (purchase, original_bill_id) it names must be of
 *    the same metal when both have one (a Mixed original or a Mixed return is not checked);
 *  - the metal rate (DocumentMetalRate: SalesReturnMetalRate / PurchaseReturnMetalRate): stored for a
 *    non-gold return, NULL on Gold / Mixed; a non-gold Fix return that posts its rate needs it above 0
 *    (a return has no hedge); an edit that posts no rate keeps the stored one.
 *
 * A purchase return's barcode lines count with their barcode's item (DocumentMetal::lineItemIds()).
 * A sales return's lines are new pieces of the posted item, so only item_id counts there.
 */
final class ReturnMetal
{
    public const SALES = 'salesreturn';

    public const PURCHASE = 'purchasereturn';

    /** kind => [classic metal input, rate class, document word, type field, original column, original word] */
    private const KINDS = [
        self::SALES => [DocumentMetal::INPUT_SALES_RETURN, SalesReturnMetalRate::class, DocumentMetal::DOCUMENT_SALES_RETURN, 'salesreturntype', 'original_invoice_id', 'invoice'],
        self::PURCHASE => [DocumentMetal::INPUT_PURCHASE_RETURN, PurchaseReturnMetalRate::class, DocumentMetal::DOCUMENT_PURCHASE_RETURN, 'purchasereturntype', 'original_bill_id', 'bill'],
    ];

    /** The classic hidden input that carries the return's metal ('salesreturnmetal' / 'purchasereturnmetal'). */
    public static function input(string $kind): string
    {
        return self::KINDS[$kind][0];
    }

    /**
     * The metal rate class of the kind (SalesReturnMetalRate / PurchaseReturnMetalRate).
     *
     * @return class-string<DocumentMetalRate>
     */
    public static function rateClass(string $kind): string
    {
        return self::KINDS[$kind][1];
    }

    /** "sales return" / "purchase return". */
    public static function document(string $kind): string
    {
        return self::KINDS[$kind][2];
    }

    /** The column / form field of the original document ('original_invoice_id' / 'original_bill_id'). */
    public static function originalField(string $kind): string
    {
        return self::KINDS[$kind][4];
    }

    /**
     * [metal, metal rate to store, error] of a save.
     *
     * @param  array<string, mixed>  $input  the post / form state: the metal ($metalKey), metal_rate, the type
     *                                       field, the original document's id and the party are read
     * @param  iterable<mixed>  $itemIds  the items of the lines (itemIds() / panelItemIds())
     * @param  object|null  $stored  the stored tbl_sales_return / tbl_purchase_return row on an edit; null = a new return
     * @param  string  $metalKey  where $input carries the metal of a new return (classic: input(); panel: 'metal_type_id')
     * @return array{0: int|null, 1: float|null, 2: string|null}
     */
    public static function check(string $kind, array $input, int|string|null $branch, iterable $itemIds, ?object $stored = null, string $metalKey = 'metal_type_id'): array
    {
        [$metal, $rate, $error] = self::resolve($kind, $input, $branch, $itemIds, $stored, $metalKey);

        return [$metal, $rate, $error[1] ?? null];
    }

    /**
     * check() of a classic post: [metal, metal rate to store, error]. The metal of a new return comes from
     * the hidden input input($kind); a purchase return's barcode lines (productbarcodeable 1) count with the
     * item of their barcode (productdetailsid).
     *
     * @return array{0: int|null, 1: float|null, 2: string|null}
     */
    public static function classic(Request $request, string $kind, int|string|null $branch, ?object $stored = null): array
    {
        return self::check($kind, $request->all(), $branch, self::itemIds($request, $kind), $stored, self::input($kind));
    }

    /**
     * check() for the panel: [metal, metal rate to store], or a validation error on the field it is about
     * (data.metal_rate, data.original_invoice_id / data.original_bill_id, else $field).
     *
     * @param  iterable<mixed>  $itemIds
     * @return array{0: int|null, 1: float|null}
     *
     * @throws ValidationException
     */
    public static function assert(string $kind, array $data, int|string|null $branch, iterable $itemIds, ?object $stored = null, string $field = 'data.details'): array
    {
        [$metal, $rate, $error] = self::resolve($kind, $data, $branch, $itemIds, $stored, 'metal_type_id');

        if ($error !== null) {
            throw ValidationException::withMessages([($error[0] ?? $field) => $error[1]]);
        }

        return [$metal, $rate];
    }

    /**
     * Why a return of $metal cannot name this original invoice (sales) / bill (purchase), or null: the
     * original has a metal and it is another one. Nothing to check for a Mixed return or a Mixed original.
     */
    public static function originalError(string $kind, ?int $metal, mixed $originalId): ?string
    {
        if ($metal === null || (int) $originalId <= 0) {
            return null;
        }

        $isSales = $kind === self::SALES;
        $original = $isSales ? ReturnNote::invoice($originalId) : ReturnNote::bill($originalId);
        $originalMetal = $original === null ? null : DocumentMetal::stored($original->metal_type_id ?? null);

        if ($originalMetal === null || $originalMetal === $metal) {
            return null;
        }

        $word = self::KINDS[$kind][5];
        $number = $isSales ? ReturnNote::invoiceNumber($original) : ReturnNote::billNumber($original);

        return 'This '.self::document($kind).' is for '.Metal::label($metal).', but its original '.$word.' '.$number
            .' is for '.Metal::label($originalMetal).'. A return gives back the metal of its original '.$word
            .': choose a '.$word.' of '.Metal::label($metal).', or enter the return for '.Metal::label($originalMetal).'.';
    }

    /**
     * The rate the lines of a return of $metal are priced at (ReturnMath header 'metalrate'): the posted / form
     * metal rate of a non-gold return; null on Gold / Mixed or when no rate is given (today's pricing).
     */
    public static function pricing(string $kind, mixed $metal, mixed $rate): ?float
    {
        return self::rateClass($kind)::pricing($metal, $rate);
    }

    /**
     * The items of a classic post's lines: item_id[]; on a purchase return also the item of every barcode
     * line's productdetailsid[] (ClassicInvoiceInput::itemIds()).
     *
     * @return list<int>
     */
    public static function itemIds(Request $request, string $kind): array
    {
        return $kind === self::PURCHASE
            ? ClassicInvoiceInput::itemIds($request)
            : DocumentMetal::lineItemIds((array) $request->input('item_id', []));
    }

    /**
     * The metal of a classic CREATE page (from ?metal=), prefixed by $prefix ('salesreturn' / 'purchasereturn'):
     * `<prefix>metal` (int|null — null while it is still to be chosen), `<prefix>metalneeded` (the branch trades
     * several metals and none valid was given), `<prefix>metaloptions` (id => name of the branch's metals) and
     * `<prefix>metalrate` (a non-gold metal's Metal Types rate to start from; null on Gold).
     *
     * @return array<string, mixed>
     */
    public static function createVars(string $kind, Request $request, int|string|null $branch): array
    {
        $posted = $request->query('metal');
        $metal = DocumentMetal::resolve($branch, $posted);

        return [
            $kind.'metal' => $metal,
            $kind.'metalneeded' => DocumentMetal::needsChoosing($branch, $posted),
            $kind.'metaloptions' => DocumentMetal::choices($branch),
            $kind.'metalrate' => self::rateClass($kind)::default($metal),
        ];
    }

    /**
     * The metal of a stored return for the classic EDIT / VIEW pages: `<kind>metal` (int|null — null = Mixed),
     * `<kind>metalneeded` (always false), `<kind>metallabel` ("Silver" / "Mixed"), `<kind>metaloptions` and
     * `<kind>metalrate` (its stored rate, else its metal's Metal Types rate; null on Gold / Mixed).
     *
     * @return array<string, mixed>
     */
    public static function storedVars(string $kind, ?object $row): array
    {
        return [
            $kind.'metal' => DocumentMetal::stored($row->metal_type_id ?? null),
            $kind.'metalneeded' => false,
            $kind.'metallabel' => DocumentMetal::label($row->metal_type_id ?? null),
            $kind.'metaloptions' => DocumentMetal::choices($row->branch ?? null),
            $kind.'metalrate' => self::rateClass($kind)::of($row),
        ];
    }

    /**
     * @return array{0: int|null, 1: float|null, 2: array{0: string|null, 1: string}|null} [metal, rate, [panel field, message]]
     */
    private static function resolve(string $kind, array $input, int|string|null $branch, iterable $itemIds, ?object $stored, string $metalKey): array
    {
        $document = self::document($kind);
        $rateClass = self::rateClass($kind);

        if ($stored === null) {
            [$metal, $error] = DocumentMetal::forNew($branch, $input[$metalKey] ?? null, $itemIds, $document);
        } else {
            $metal = DocumentMetal::stored($stored->metal_type_id ?? null);
            $error = DocumentMetal::editError($stored->metal_type_id ?? null, $itemIds, $document);
        }
        if ($error !== null) {
            return [$metal, null, [null, $error]];
        }

        // the original document names the return's metal (only when it belongs to the party, as ReturnNote::noteColumns() stores it)
        $originalField = self::originalField($kind);
        $originalId = (int) ($input[$originalField] ?? 0);
        $belongs = $originalId > 0 && ($kind === self::SALES
            ? ReturnNote::invoiceBelongsTo($originalId, $input['party'] ?? null)
            : ReturnNote::billBelongsTo($originalId, $input['party'] ?? null));
        if ($belongs && ($error = self::originalError($kind, $metal, $originalId)) !== null) {
            return [$metal, null, ['data.'.$originalField, $error]];
        }

        // a return has no hedge: a non-gold Fix return needs its rate above 0, an Unfix one prices no metal
        $rate = $input[DocumentMetalRate::INPUT] ?? null;
        if (($error = $rateClass::error($metal, $rate, $input[self::KINDS[$kind][3]] ?? null, null)) !== null) {
            return [$metal, null, ['data.'.DocumentMetalRate::INPUT, $error]];
        }

        // an edit that posts no rate (an old form) keeps the stored one
        $save = $stored !== null && ! $rateClass::given($rate) ? $rateClass::of((object) ['metal_type_id' => $metal, 'metal_rate' => $stored->metal_rate ?? null]) : $rateClass::forSave($metal, $rate);

        return [$metal, $save, null];
    }
}
