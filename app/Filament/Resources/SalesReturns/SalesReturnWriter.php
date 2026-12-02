<?php

namespace App\Filament\Resources\SalesReturns;

use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Support\ReturnItemPicker;
use App\Filament\Support\ReturnMath;
use App\Models\SalesReturn;
use App\Support\Legacy;
use App\Support\ReturnMetal;
use App\Support\ReturnNote;
use App\Support\TaxCodeOverride;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The database writes of the ported EntersalesreturnController::store() and
 * EditsalesreturnController::store() (legacy entersalesreturn.php /
 * editsalesreturn.php), driven by the Filament form state instead of $_POST.
 *
 * create() / update() also record the "Added" / "Edited" sales return audit event.
 *
 * One metal per return (App\Support\ReturnMetal): create() stores the return's metal (form state
 * `metal_type_id`: the page's ?metal=, else the branch's only metal, else its lines') and update() keeps
 * the stored one; a line of another metal, or an original invoice of another metal, is refused.
 * `metal_rate` (App\Support\SalesReturnMetalRate): a non-gold return's price of one pure gram — stored,
 * and its lines priced at it by recompute() (ReturnMath header 'metalrate'); NULL on Gold / Mixed.
 *
 * Call inside DB::transaction().
 */
final class SalesReturnWriter
{
    /** Server-side recompute of every line (mutateFormDataBeforeCreate / Save). */
    public static function recompute(array $data): array
    {
        $header = [
            'tax' => $data['salesreturntax'] ?? 1,
            'metalozrate' => $data['metalozrate'] ?? 0,
            'exchangerate' => $data['exchangerate'] ?? 1,
            // a non-gold return's lines at its own metal rate (null: Gold / Mixed, or no rate given — today's pricing)
            'metalrate' => ReturnMetal::pricing(ReturnMetal::SALES, $data['metal_type_id'] ?? null, $data['metal_rate'] ?? null),
        ];

        foreach ((array) ($data['details'] ?? []) as $key => $line) {
            if (is_array($line)) {
                $data['details'][$key] = self::recomputeLine($line, $header, ! empty($data['making_entry']));
            }
        }

        return $data;
    }

    /**
     * A line is priced from its making on the "Enter making" form (legacy entersalesreturn2.php) and when it
     * was picked from the party's invoices (entersalesreturn1.php); otherwise from its subtotal (entersalesreturn.php).
     */
    public static function makingDriven(array $line, bool $makingEntry): bool
    {
        return $makingEntry || (int) ($line['previousinvoiceid'] ?? 0) > 0;
    }

    /** @param  array<string, mixed>  $header  tax, metalozrate, exchangerate */
    public static function recomputeLine(array $line, array $header, bool $makingEntry): array
    {
        return self::makingDriven($line, $makingEntry)
            ? ReturnMath::recomputeSalesLineFromMaking($line, $header)
            : ReturnMath::recomputeSalesLine($line, $header);
    }

    /** FTA plan F7: a tax credit note names its original invoice and credits no more than it sold. */
    private static function guardOriginal(array $data, ?int $returnId): void
    {
        if (($error = ReturnNote::salesReturnError($data, $data['party'] ?? null, $returnId)) !== null) {
            throw ValidationException::withMessages(['data.original_invoice_id' => $error]);
        }

        // FTA plan R1.1: the tax codes chosen for lines
        if (($taxError = TaxCodeOverride::error('salesreturn', (int) ($data['salesreturntax'] ?? 1) === 1, TaxCodeOverride::fromItems((array) ($data['details'] ?? [])), $returnId)) !== null) {
            throw ValidationException::withMessages(['data.details' => $taxError]);
        }
    }

    /** The tbl_sales_return columns store() took from $_POST (creator / branch added by the caller). */
    public static function headerColumns(array $data): array
    {
        $totals = ReturnMath::totals((array) ($data['details'] ?? []), $data['roundoff'] ?? 0, $data['salesreturntax'] ?? 1, $data['salesreturntype'] ?? null);

        return [
            'salesreturntype' => (int) ($data['salesreturntype'] ?? 0),
            'salesreturntax' => (int) ($data['salesreturntax'] ?? 0),
            'salesreturnrefnumber' => (string) ($data['salesreturnrefnumber'] ?? ''),
            ...ReturnNote::noteColumns('invoice', $data, $data['party'] ?? null),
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
            'subtotalmaking' => $totals['subtotalmaking'],
            'totalmaking' => $totals['totalmaking'],
            'subtotal' => $totals['subtotal'],
            'vat' => $totals['vat'],
            'roundoff' => ReturnMath::n($data['roundoff'] ?? 0),
            'total' => $totals['total'],
        ];
    }

    /**
     * entersalesreturn.php: header + details + barcodes / non-barcode stock.
     *
     * @return array{0: SalesReturn, 1: int} the record and the number of barcodes created
     */
    public static function create(array $data): array
    {
        self::guardOriginal($data, null);
        $branch = (int) ($data['branch'] ?? 0);
        // App\Support\ReturnMetal: a return is for one metal — the page's (?metal=), else the branch's only metal, else its lines'
        [$metal, $metalRate] = ReturnMetal::assert(ReturnMetal::SALES, $data, $branch, self::itemIds($data));

        $id = DB::table('tbl_sales_return')->insertGetId(self::headerColumns($data) + [
            'metal_type_id' => $metal,
            'metal_rate' => $metalRate,
            'creator' => Legacy::userId(),
            'branch' => $branch,
        ]);

        $created = self::insertDetails($id, (array) ($data['details'] ?? []), $branch);

        recordSalesReturnAudit($id, 'Added', Legacy::userId());

        return [SalesReturn::query()->findOrFail($id), $created];
    }

    /**
     * editsalesreturn.php: undo the stock effect of the old details, delete them,
     * update the header and insert the new details (new barcodes are generated).
     *
     * @return array{0: SalesReturn, 1: int}
     */
    public static function update(SalesReturn $record, array $data): array
    {
        self::guardOriginal($data, (int) $record->getKey());
        $id = (int) $record->getKey();
        $branch = (int) ($data['branch'] ?? $record->branch);
        // App\Support\ReturnMetal: the lines stay of the return's metal, which an edit never changes (a Mixed return, NULL, keeps today's rules)
        [, $metalRate] = ReturnMetal::assert(ReturnMetal::SALES, $data, $branch, self::itemIds($data), DB::table('tbl_sales_return')->where('id', $id)->first(['metal_type_id', 'metal_rate']));
        $before = captureSalesReturnState($id);

        self::reverseDetails($id);

        DB::table('tbl_sales_return')->where('id', $id)->update(self::headerColumns($data) + ['metal_rate' => $metalRate]);

        $created = self::insertDetails($id, (array) ($data['details'] ?? []), $branch);

        recordSalesReturnAudit($id, 'Edited', Legacy::userId(), $before);

        return [$record->refresh(), $created];
    }

    /**
     * The items of the form state's lines (a sales return's pieces are new barcodes of the line's item).
     *
     * @return list<mixed>
     */
    public static function itemIds(array $data): array
    {
        return array_column(array_filter((array) ($data['details'] ?? []), 'is_array'), 'item_id');
    }

    /** The per-line loop of store(): details row, then barcodes (in_type 7) or tbl_item_nonbarcode. */
    public static function insertDetails(int $salesreturnId, array $details, int $branch): int
    {
        $created = 0;

        foreach ($details as $line) {
            if (! is_array($line)) {
                continue;
            }

            $itemId = (int) ($line['item_id'] ?? 0);
            $purity = ReturnMath::n($line['purity'] ?? 0);
            $quantity = ReturnMath::n($line['quantity'] ?? 0);
            $gweight = ReturnMath::n($line['gweight'] ?? 0);
            $pweight = ReturnMath::n($line['pweight'] ?? 0);
            $unitmaking = ReturnMath::n($line['unitmaking'] ?? 0);

            $detailsId = DB::table('tbl_sales_return_details')->insertGetId([
                'salesreturn_id' => $salesreturnId,
                'item_id' => $itemId,
                'description' => (string) ($line['description'] ?? ''),
                'purity' => $purity,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'unitmaking' => $unitmaking,
                'totalmaking' => ReturnMath::n($line['totalmaking'] ?? 0),
                'subtotal' => ReturnMath::n($line['subtotal'] ?? 0),
                'vat' => ReturnMath::n($line['vat'] ?? 0),
                'total' => ReturnMath::n($line['total'] ?? 0),
                'branch' => $branch,
            ] + TaxCodeOverride::columns($line['tax_code'] ?? null, $line['tax_code_reason'] ?? null));

            $barcodeable = (int) ($line['barcodeable'] ?? 0);

            if ($barcodeable === 1) {
                foreach ((array) ($line['pieces'] ?? []) as $piece) {
                    if (! is_array($piece)) {
                        continue;
                    }

                    $dgweight = ReturnMath::n($piece['dgweight'] ?? 0);

                    // entersalesreturn1.php: a line picked from an invoice remembers it, where the columns exist
                    $previous = (int) ($line['previousinvoiceid'] ?? 0) > 0 && InvoicedItemPicker::hasPreviousColumns()
                        ? ['previousbarcode' => (int) ($line['previousbarcode'] ?? 0), 'previousinvoiceid' => (int) $line['previousinvoiceid']]
                        : [];

                    $barcodeId = DB::table('tbl_item_barcode')->insertGetId($previous + [
                        'in_type' => SalesReturnForm::IN_TYPE,
                        'in_ref_id' => $salesreturnId,
                        'in_ref_details_id' => $detailsId,
                        'item_id' => $itemId,
                        'description' => (string) ($line['description'] ?? ''),
                        'purity' => $purity,
                        'gweight' => $dgweight,
                        'gweighttag' => ReturnMath::n($piece['dgweighttag'] ?? 0),
                        'remarks' => (string) ($piece['dremarks'] ?? ''),
                        'location' => (int) ($piece['dlocation'] ?? 0),
                        'pweight' => $dgweight * $purity,
                        'unitmaking' => $unitmaking,
                        'branch' => $branch,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $barcodeId)->update([
                        'barcode' => generatebarcode($barcodeId),
                    ]);

                    $created++;
                }
            } elseif ($barcodeable === 2) {
                $count = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->count();

                if ($count == 1) {
                    nonbarcode_blend_rate($itemId, $branch, $gweight, $unitmaking);
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [$quantity, $gweight, $pweight, $itemId, $branch]
                    );
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $itemId,
                        'rem_qty' => $quantity,
                        'rem_gweight' => $gweight,
                        'rem_pweight' => $pweight,
                        'unitmaking' => $unitmaking,
                        'branch' => $branch,
                    ]);
                }
            }
        }

        return $created;
    }

    /** The "undo" loop of editsalesreturn.php, then the details are deleted. */
    public static function reverseDetails(int $salesreturnId): void
    {
        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $salesreturnId)->get() as $detail) {
            $item = DB::table('tbl_item')->where('id', (int) $detail->item_id)->first();

            if ($item && (int) $item->barcodeable === 1) {
                DB::table('tbl_item_barcode')->where('in_type', SalesReturnForm::IN_TYPE)->where('in_ref_details_id', $detail->id)->delete();
            } elseif ($item && (int) $item->barcodeable === 2) {
                DB::update(
                    'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                    [(float) $detail->quantity, (float) $detail->gweight, (float) $detail->pweight, (int) $detail->item_id, (int) $detail->branch]
                );
            }
        }

        DB::table('tbl_sales_return_details')->where('salesreturn_id', $salesreturnId)->delete();
    }

    /**
     * The edit page's prefill: details with their item flags and the barcodes each
     * detail created (the legacy modal fetched them with ajaxfetchbarcodedetails).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function loadDetails(int $salesreturnId): array
    {
        $lines = [];

        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $salesreturnId)->orderBy('id')->get() as $row) {
            $item = ReturnItemPicker::item($row->item_id);
            $barcodeable = (int) ($item->barcodeable ?? 0);

            $pieces = [];
            if ($barcodeable === 1) {
                $barcodes = DB::table('tbl_item_barcode')
                    ->where('in_type', SalesReturnForm::IN_TYPE)
                    ->where('in_ref_id', $salesreturnId)
                    ->where('in_ref_details_id', $row->id)
                    ->orderBy('id')->get();

                foreach ($barcodes as $b) {
                    $pieces[] = [
                        'did' => (int) $b->id,
                        'dbarcode' => (string) $b->barcode,
                        'dgweight' => (float) $b->gweight,
                        'dgweighttag' => (float) $b->gweighttag,
                        'dremarks' => (string) $b->remarks,
                        'dlocation' => (int) $b->location,
                        'dnotavailable' => ((int) $b->available === 0 && (int) $b->layaway === 0 && (int) $b->soldtoshopify === 0) ? '' : 'readonly',
                    ];
                }

                // legacy showed max(existing, quantity) rows
                while (count($pieces) < (int) $row->quantity) {
                    $pieces[] = SalesReturnForm::blankPiece();
                }
            }

            $lines[] = [
                'indetailsid' => (int) $row->id,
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
                'pieces' => $pieces,
            ];
        }

        return $lines;
    }
}
