<?php

namespace App\Filament\Resources\PurchaseReturns;

use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Models\PurchaseReturn;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\PurityDifference;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The database writes of the ported EnterpurchasereturnController::store() and
 * EditpurchasereturnController::store() (legacy enterpurchasereturn.php /
 * editpurchasereturn.php), driven by the Filament form state instead of $_POST.
 *
 * create() / update() also record the "Added" / "Edited" purchase return audit event.
 *
 * One metal per return (App\Support\ReturnMetal): create() stores the return's metal (form state
 * `metal_type_id`: the page's ?metal=, else the branch's only metal, else its lines' — a barcode line counts
 * with its barcode's item) and update() keeps the stored one; a line of another metal, or an original bill of
 * another metal, is refused. `metal_rate` (App\Support\PurchaseReturnMetalRate): a non-gold return's price
 * of one pure gram — stored, and its lines priced at it by recompute() (ReturnMath header 'metalrate');
 * NULL on Gold / Mixed.
 *
 * Call inside DB::transaction().
 */
final class PurchaseReturnWriter
{
    /** Server-side recompute of every line (mutateFormDataBeforeCreate / Save). */
    public static function recompute(array $data, bool $vatOnMaking): array
    {
        $header = [
            'tax' => $data['purchasereturntax'] ?? 1,
            'metalozrate' => $data['metalozrate'] ?? 0,
            'exchangerate' => $data['exchangerate'] ?? 1,
            // a non-gold return's lines at its own metal rate (null: Gold / Mixed, or no rate given — today's pricing)
            'metalrate' => ReturnMetal::pricing(ReturnMetal::PURCHASE, $data['metal_type_id'] ?? null, $data['metal_rate'] ?? null),
        ];

        foreach ((array) ($data['details'] ?? []) as $key => $line) {
            if (is_array($line)) {
                $data['details'][$key] = ReturnMath::recomputePurchaseLine($line, $header, $vatOnMaking);
            }
        }

        return $data;
    }

    /** The tbl_purchase_return columns store() took from $_POST (creator / branch added by the caller). */
    public static function headerColumns(array $data): array
    {
        $totals = ReturnMath::totals((array) ($data['details'] ?? []), $data['roundoff'] ?? 0, $data['purchasereturntax'] ?? 1, $data['purchasereturntype'] ?? null);

        return [
            'purchasereturntype' => (int) ($data['purchasereturntype'] ?? 0),
            'purchasereturntax' => (int) ($data['purchasereturntax'] ?? 0),
            'purchasereturnrefnumber' => (string) ($data['purchasereturnrefnumber'] ?? ''),
            ...ReturnNote::noteColumns('bill', $data, $data['party'] ?? null),
            'metalozrate' => ReturnMath::n($data['metalozrate'] ?? 0),
            'metalgrate' => ReturnMath::n($data['metalgrate'] ?? 0),
            'metalexchangerate' => ReturnMath::n($data['metalexchangerate'] ?? 0),
            'date' => todbdate($data['date'] ?? null, '1970-01-01'),
            'party' => (int) ($data['party'] ?? 0),
            'currency' => (int) ($data['currency'] ?? 0),
            'exchangerate' => ReturnMath::n($data['exchangerate'] ?? 0),
            'totalquantity' => $totals['totalquantity'],
            'totalgweight' => $totals['totalgweight'],
            'totalpweight' => $totals['totalpweight'],
            // App\Support\PurityDifference: onReturn() sums them from the lines
            'totalpuritydiff' => (float) ($data['totalpuritydiff'] ?? 0),
            'totalpuritydiffvalue' => (float) ($data['totalpuritydiffvalue'] ?? 0),
            'subtotalmaking' => $totals['subtotalmaking'],
            'totalmaking' => $totals['totalmaking'],
            'subtotal' => $totals['subtotal'],
            'vat' => $totals['vat'],
            'roundoff' => ReturnMath::n($data['roundoff'] ?? 0),
            'total' => $totals['total'],
        ];
    }

    /** enterpurchasereturn.php: header + details + barcodes out / non-barcode stock. */
    public static function create(array $data): PurchaseReturn
    {
        self::guardReasonCode($data);
        self::guardTaxCodes($data, null);
        $branch = (int) ($data['branch'] ?? 0);
        // App\Support\ReturnMetal: a return is for one metal — the page's (?metal=), else the branch's only metal, else its lines'
        [$metal, $metalRate] = ReturnMetal::assert(ReturnMetal::PURCHASE, $data, $branch, self::itemIds($data));
        // the supplier is debited the actual purity, the stock gives the line out at the one it is held at
        $data = PurityDifference::onReturn($data);

        $id = DB::table('tbl_purchase_return')->insertGetId(self::headerColumns($data) + [
            'metal_type_id' => $metal,
            'metal_rate' => $metalRate,
            'creator' => Legacy::userId(),
            'branch' => $branch,
        ]);

        self::insertDetails($id, (array) ($data['details'] ?? []), $branch);

        recordPurchaseReturnAudit($id, 'Added', Legacy::userId());

        return PurchaseReturn::query()->findOrFail($id);
    }

    /**
     * editpurchasereturn.php: release the old barcodes / stock, delete the details and
     * the VAT payment rows, update the header and insert the new details.
     */
    public static function update(PurchaseReturn $record, array $data): PurchaseReturn
    {
        $id = (int) $record->getKey();
        self::guardReasonCode($data);
        self::guardTaxCodes($data, $id);
        $branch = (int) ($data['branch'] ?? $record->branch);
        // App\Support\ReturnMetal: the lines stay of the return's metal, which an edit never changes (a Mixed return, NULL, keeps today's rules)
        [, $metalRate] = ReturnMetal::assert(ReturnMetal::PURCHASE, $data, $branch, self::itemIds($data), DB::table('tbl_purchase_return')->where('id', $id)->first(['metal_type_id', 'metal_rate']));
        $data = PurityDifference::onReturn($data);
        $before = capturePurchaseReturnState($id);

        self::reverseDetails($id);

        // Legacy: "delete from tbl_transaction_currency where purchasereturnidpaidvat = id".
        // The column does not exist, so the statement failed silently (PDO silent mode)
        // and nothing was deleted; keep that behaviour without crashing.
        if (Schema::hasColumn('tbl_transaction_currency', 'purchasereturnidpaidvat')) {
            DB::table('tbl_transaction_currency')->where('purchasereturnidpaidvat', $id)->delete();
        }

        DB::table('tbl_purchase_return')->where('id', $id)->update(self::headerColumns($data) + ['metal_rate' => $metalRate]);

        self::insertDetails($id, (array) ($data['details'] ?? []), $branch);

        recordPurchaseReturnAudit($id, 'Edited', Legacy::userId(), $before);

        return $record->refresh();
    }

    /**
     * The items of the form state's lines: each line's item, and a barcode line's barcode's item (its metal decides,
     * App\Support\DocumentMetal::lineItemIds()).
     *
     * @return list<int>
     */
    public static function itemIds(array $data): array
    {
        $items = $barcodes = [];
        foreach (array_filter((array) ($data['details'] ?? []), 'is_array') as $line) {
            $items[] = $line['item_id'] ?? null;
            $decoded = ReturnItemPicker::decode($line['item_details'] ?? null);
            if ($decoded['kind'] === 'barcode') {
                $barcodes[] = $decoded['id'];
            }
        }

        return DocumentMetal::lineItemIds($items, $barcodes);
    }

    /** E-invoicing W0b: the credit note reason code of a self-billed credit note (ReturnNote::purchaseReturnError()). */
    private static function guardReasonCode(array $data): void
    {
        if (($error = ReturnNote::purchaseReturnError($data, $data['party'] ?? null)) !== null) {
            throw ValidationException::withMessages(['data.credit_note_reason_code' => $error]);
        }
    }

    /** FTA plan R1.1: the tax codes chosen for lines (TaxCodeOverride::error()). */
    private static function guardTaxCodes(array $data, ?int $returnId): void
    {
        if (($error = TaxCodeOverride::error('purchasereturn', (int) ($data['purchasereturntax'] ?? 1) === 1, TaxCodeOverride::fromItems((array) ($data['details'] ?? [])), $returnId)) !== null) {
            throw ValidationException::withMessages(['data.details' => $error]);
        }
    }

    /** The per-line loop of store(): details row, then barcode out (out_type 6) or tbl_item_nonbarcode. */
    public static function insertDetails(int $purchasereturnId, array $details, int $branch): void
    {
        foreach ($details as $line) {
            if (! is_array($line)) {
                continue;
            }

            $decoded = ReturnItemPicker::decode($line['item_details'] ?? null);
            $itemId = (int) ($line['item_id'] ?? 0);
            $quantity = ReturnMath::n($line['quantity'] ?? 0);
            $gweight = ReturnMath::n($line['gweight'] ?? 0);
            $pweight = ReturnMath::n($line['pweight'] ?? 0);
            $stockPweight = PurityDifference::stockWeight($line); // App\Support\PurityDifference

            $detailsId = DB::table('tbl_purchase_return_details')->insertGetId([
                'purchasereturn_id' => $purchasereturnId,
                'item_id' => $itemId,
                'item_details_id' => $decoded['id'],
                'description' => (string) ($line['description'] ?? ''),
                'purity' => ReturnMath::n($line['purity'] ?? 0),
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'unitmaking' => ReturnMath::n($line['unitmaking'] ?? 0),
                'totalmaking' => ReturnMath::n($line['totalmaking'] ?? 0),
                'subtotal' => ReturnMath::n($line['subtotal'] ?? 0),
                'vat' => ReturnMath::n($line['vat'] ?? 0),
                'total' => ReturnMath::n($line['total'] ?? 0),
                'branch' => $branch,
                'standard_purity' => (float) ($line['standard_purity'] ?? 0),
                'purity_diff' => (float) ($line['purity_diff'] ?? 0),
                'purity_diff_value' => (float) ($line['purity_diff_value'] ?? 0),
            ] + TaxCodeOverride::columns($line['tax_code'] ?? null, $line['tax_code_reason'] ?? null));

            $barcodeable = (int) ($line['barcodeable'] ?? 0);

            if ($barcodeable === 1) {
                DB::table('tbl_item_barcode')->where('id', $decoded['id'])->update([
                    'out_type' => PurchaseReturnForm::OUT_TYPE,
                    'out_ref_id' => $purchasereturnId,
                    'out_ref_details_id' => $detailsId,
                ]);

                DB::table('tbl_item_barcode')->where('id', $decoded['id'])->update(['available' => 1]);
            } elseif ($barcodeable === 2) {
                $count = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->count();

                if ($count == 1) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $itemId)
                        ->where('branch', $branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty - '.$quantity),
                            'rem_gweight' => DB::raw('rem_gweight - '.$gweight),
                            'rem_pweight' => DB::raw('rem_pweight - '.$stockPweight),
                        ]);
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $itemId,
                        'rem_qty' => -1 * $quantity,
                        'rem_gweight' => -1 * $gweight,
                        'rem_pweight' => -1 * $stockPweight,
                        'unitmaking' => fetchnonbarcodemakingrate($itemId, $branch),
                        'branch' => $branch,
                    ]);
                }
            }
        }
    }

    /** The "reverse" loop of editpurchasereturn.php, then the details are deleted. */
    public static function reverseDetails(int $purchasereturnId): void
    {
        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $purchasereturnId)->get() as $detail) {
            $item = DB::table('tbl_item')->where('id', $detail->item_id)->first();

            if (($item->barcodeable ?? null) == 1) {
                DB::table('tbl_item_barcode')->where('id', $detail->item_details_id)->update([
                    'out_type' => 0,
                    'out_ref_id' => 0,
                    'out_ref_details_id' => 0,
                    'available' => 0,
                ]);
            } elseif (($item->barcodeable ?? null) == 2) {
                // back at the rate it left at: the line's making is what the supplier credited, not the stock's rate, so the rate is left alone (nonbarcode_blend_rate())
                DB::table('tbl_item_nonbarcode')
                    ->where('item_id', $detail->item_id)
                    ->where('branch', $detail->branch)
                    ->update([
                        'rem_qty' => DB::raw('rem_qty + '.(float) $detail->quantity),
                        'rem_gweight' => DB::raw('rem_gweight + '.(float) $detail->gweight),
                        'rem_pweight' => DB::raw('rem_pweight + '.PurityDifference::stockWeight($detail)),
                    ]);
            }
        }

        DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $purchasereturnId)->delete();
    }

    /**
     * The edit page's prefill (editpurchasereturn.php JavaScript): the item select held
     * the barcode id for barcodeable lines and "0<item id>" for non-barcode ones.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function loadDetails(int $purchasereturnId): array
    {
        $lines = [];

        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $purchasereturnId)->orderBy('id')->get() as $row) {
            $item = ReturnItemPicker::item($row->item_id);
            $barcodeable = (int) ($item->barcodeable ?? 0);

            $lines[] = [
                'item_details' => $barcodeable === 1
                    ? ReturnItemPicker::encodeBarcode($row->item_details_id)
                    : ReturnItemPicker::encodeNonBarcode($row->item_details_id),
                'item_id' => (int) $row->item_id,
                'description' => (string) $row->description,
                'purity' => (float) $row->purity,
                'quantity' => (int) $row->quantity,
                'gweight' => (float) $row->gweight,
                'pweight' => (float) $row->pweight,
                'unitmaking' => (float) $row->unitmaking,
                'totalmaking' => (float) $row->totalmaking,
                'subtotal' => (float) $row->subtotal,
                'vat' => (float) $row->vat,
                'total' => (float) $row->total,
                'taxable' => (int) ($item->taxable ?? 0),
                // FTA plan R1.1: a tax code a user chose stays on the line
                'tax_code' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code : null,
                'tax_code_reason' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code_reason : null,
                // not stored on the line: the karat comes back from the item, for KaratPricing
                'karat' => (string) ($item->karat ?? ''),
                'barcodeable' => $barcodeable,
            ];
        }

        return $lines;
    }
}
