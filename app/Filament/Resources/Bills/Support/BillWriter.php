<?php

namespace App\Filament\Resources\Bills\Support;

use App\Exceptions\SupplierCreditException;
use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Support\BillMath;
use App\Models\BillNumber;
use App\Support\BillImport;
use App\Support\BillMetalRate;
use App\Support\BillReference;
use App\Support\BillStones;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
use App\Support\HedgeFixing;
use App\Support\MakingVat;
use App\Support\NoGoldValue;
use App\Support\PurityDifference;
use App\Support\SupplierCredit;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The database writes of the ported EnterbillController / EnterbillwholesaleController /
 * EditbillController / EditbillwholesaleController store() methods, fed from the
 * Filament form state instead of $_POST. Call inside a transaction.
 * create() / update() also record the "Added" / "Edited" bill audit event.
 *
 * Form state → legacy names:
 *   branch              enterbillbranch / editbillbranch
 *   purchaser           billpurchaser
 *   exchangerate        exchangerateenterbill / exchangerateeditbill
 *   details[]           item_id[] productdesc[] productpurity[] productqty[] productgweight[] productpweight[]
 *                       productunitmaking[] producttotalmaking[] productsubtotal[] productvat[] producttotal[]
 *                       productbarcodeable[] productindetailsid[]
 *   details[].pieces[]  dproductid[] countrowtypes[] dgweight[] dgweighttag[] dremarks[] dlocation[] did[] dbarcode[] dnotavailable[]
 *                       dstoneweight[] (the piece's stones, App\Support\BillStones)
 *   details[] stones    stone_weight stone_rate stone_value (App\Support\Stones; BillMath::recomputeLine() works the value out)
 *   payments[]          paymentmethod[] paymentbank[] paymentamount[]
 *   supplier_credit     suppliercredit (App\Support\SupplierCredit: the part settled from the supplier's credit)
 *   metal_type_id       billmetal (App\Support\DocumentMetal: the bill's one metal; create only, an edit keeps the stored one)
 *   metal_rate          metal_rate (App\Support\BillMetalRate: a non-gold bill's price of one pure gram; NULL on Gold / Mixed)
 */
final class BillWriter
{
    public const IN_TYPE = 1;

    /**
     * Server-side recomputation of every stored figure (the legacy page trusted the
     * browser; the brief asks the totals never to depend on it).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, string $variant, string $operation): array
    {
        $header = [
            'billtax' => (int) ($data['billtax'] ?? 2),
            'metalozrate' => BillMath::n($data['metalozrate'] ?? 0),
            'exchangerate' => BillMath::n($data['exchangerate'] ?? 1),
            'karatrates' => (bool) ($data['karatrates'] ?? true),
            // Hedge (Unfix or Fix): the lines' VAT on the making only (App\Support\HedgeFixing)
            'hedged' => HedgeFixing::vatOnMaking($data['billtype'] ?? null, $data['billhedgetype'] ?? null),
            // a non-gold bill's lines are priced at its own metal rate (App\Support\BillMetalRate; null on Gold / Mixed)
            'metalrate' => BillMetalRate::forSave($data['metal_type_id'] ?? null, $data[BillMetalRate::INPUT] ?? null),
            // "Don't use gold value" (Unfix W/O Hedge only): the lines carry the making only
            NoGoldValue::FIELD => NoGoldValue::active($data[NoGoldValue::FIELD] ?? false, $data['billtype'] ?? null, $data['billhedgetype'] ?? null),
        ];
        $data[NoGoldValue::FIELD] = $header[NoGoldValue::FIELD] ? 1 : 0;
        $data[BillMetalRate::INPUT] = $header['metalrate'];
        unset($data['karatrates']);   // a form switch for this save only, not a tbl_bill column
        $divide = BillForm::dividesMetalByExchangeRate($variant, $operation);

        $details = [];
        foreach ((array) ($data['details'] ?? []) as $key => $line) {
            if (! is_array($line)) {
                continue;
            }
            $line = BillMath::recomputeLine($line, $header, $variant, $divide);
            $line['pieces'] = (int) ($line['barcodeable'] ?? 0) === 1 ? array_values(array_filter((array) ($line['pieces'] ?? []), 'is_array')) : [];
            $details[$key] = $line;
        }
        $data['details'] = $details;
        $data['payments'] = array_values(array_filter((array) ($data['payments'] ?? []), 'is_array'));

        $totals = BillMath::totals($details, $data['roundoff'] ?? 0, $data['payments']);
        $data['totalquantity'] = $totals['totalquantity'];
        $data['totalgweight'] = $totals['totalgweight'];
        $data['totalpweight'] = $totals['totalpweight'];
        $data['totalstoneweight'] = $totals['totalstoneweight'];
        $data['totalstonevalue'] = $totals['totalstonevalue'];
        $data['subtotalmaking'] = $totals['subtotalmaking'];
        $data['totalmaking'] = TaxCodeOverride::anyIn($details)
            // FTA plan R1.1: with an overridden line the VAT on the making is worked out line by line
            ? TaxCodeOverride::totalMaking($details, $totals['subtotalmaking'], $header['billtax'] === 1)
            : BillMath::headerTotalMaking($totals['subtotalmaking'], $header['billtax']);
        // an Unfix bill's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, its lines carry the VAT on their making only (header 'hedged')
        $data['totalmaking'] = MakingVat::total($data['billtype'] ?? null, $header['billtax'], $details, (float) $totals['subtotalmaking'], (float) $data['totalmaking'], $data['billhedgetype'] ?? null);
        $data['subtotal'] = $totals['subtotal'];
        $data['vat'] = $totals['vat'];
        $data['roundoff'] = BillMath::n($data['roundoff'] ?? 0);
        $data['total'] = $totals['total'];
        $data['metalozrate'] = $header['metalozrate'];
        $data['metalgrate'] = BillMath::n($data['metalgrate'] ?? 0);
        $data['metalexchangerate'] = BillMath::n($data['metalexchangerate'] ?? 0);
        $data['exchangerate'] = $header['exchangerate'];
        $data['date'] = todbdate((string) ($data['date'] ?? ''), date('Y-m-d'));
        $data['supplier_credit'] = BillMath::a(BillMath::n($data['supplier_credit'] ?? 0));

        return $data;
    }

    /** tbl_bill columns shared by the insert and the update. */
    private static function billColumns(array $data, ?int $billId = null): array
    {
        // FTA plan F10: a supplier's invoice number is entered on one bill only
        if (($refError = BillReference::duplicateError($data['party'] ?? null, $data['billrefnumber'] ?? '', $billId)) !== null) {
            throw ValidationException::withMessages(['data.billrefnumber' => $refError]);
        }

        // FTA plan R1.1: the tax codes chosen for lines
        if (($taxError = TaxCodeOverride::error('bill', (int) ($data['billtax'] ?? 2) === 1, TaxCodeOverride::fromItems((array) ($data['details'] ?? [])), $billId)) !== null) {
            throw ValidationException::withMessages(['data.details' => $taxError]);
        }

        // a non-gold Fix or hedged bill needs its metal rate (App\Support\BillMetalRate)
        $metal = $data['metal_type_id'] ?? null;
        $nonGold = BillMetalRate::applies($metal);
        if (($rateError = BillMetalRate::error($metal, $data[BillMetalRate::INPUT] ?? null, $data['billtype'] ?? null, $data['billhedgetype'] ?? null)) !== null) {
            throw ValidationException::withMessages(['data.'.BillMetalRate::INPUT => $rateError]);
        }

        // Hedge fixes the price of Unfix gold only, at the bill's rate (App\Support\HedgeFixing) — a non-gold bill's own metal rate
        $hedgeRate = BillMetalRate::hedgeRate($metal, $data[BillMetalRate::INPUT] ?? null, $data['metalozrate'] ?? 0);
        if (($hedge = HedgeFixing::problem($data['billtype'] ?? null, $data['billhedgetype'] ?? null, $hedgeRate, 'bill')) !== null) {
            $rateField = $nonGold ? 'data.'.BillMetalRate::INPUT : 'data.metalozrate';
            throw ValidationException::withMessages([($hedge['field'] === 'rate' ? $rateField : 'data.billhedgetype') => $hedge['message']]);
        }

        // FTA plan F5: the import details, with the classic pages' rules (the form validates them too)
        [$import, $importError] = BillImport::fromInput($data);
        if ($importError !== null) {
            throw ValidationException::withMessages(['data.'.$importError['field'] => $importError['message']]);
        }

        return $import + [
            'billtype' => (int) $data['billtype'],
            'billhedgetype' => (int) $data['billhedgetype'],
            'billtax' => (int) $data['billtax'],
            'billrefnumber' => (string) ($data['billrefnumber'] ?? ''),
            NoGoldValue::FIELD => (int) ($data[NoGoldValue::FIELD] ?? 0),
            'metalozrate' => (float) $data['metalozrate'],
            'metalgrate' => (float) $data['metalgrate'],
            'metalexchangerate' => (float) $data['metalexchangerate'],
            BillMetalRate::INPUT => BillMetalRate::forSave($metal, $data[BillMetalRate::INPUT] ?? null),
            'date' => $data['date'],
            'party' => (int) $data['party'],
            'currency' => (int) ($data['currency'] ?? 0),
            'exchangerate' => (float) $data['exchangerate'],
            'totalquantity' => (float) $data['totalquantity'],
            'totalgweight' => (float) $data['totalgweight'],
            'totalpweight' => (float) $data['totalpweight'],
            'subtotalmaking' => (float) $data['subtotalmaking'],
            'totalmaking' => (float) $data['totalmaking'],
            'subtotal' => (float) $data['subtotal'],
            'vat' => (float) $data['vat'],
            'roundoff' => (float) $data['roundoff'],
            'total' => (float) $data['total'],
            'purchaser' => (int) $data['purchaser'],
            'supplier_credit' => (float) ($data['supplier_credit'] ?? 0),
            // stones (App\Support\Stones): normalize() sums them from the lines
            'totalstoneweight' => (float) ($data['totalstoneweight'] ?? 0),
            'totalstonevalue' => (float) ($data['totalstonevalue'] ?? 0),
            // App\Support\PurityDifference: onBill() sums them from the lines
            'totalpuritydiff' => (float) ($data['totalpuritydiff'] ?? 0),
            'totalpuritydiffvalue' => (float) ($data['totalpuritydiffvalue'] ?? 0),
        ];
    }

    /** The pieces' stone weights of every barcoded line add up to the line's (App\Support\BillStones), refused on the lines otherwise. */
    private static function guardPieceStones(array $data): void
    {
        $number = 0;
        foreach ((array) ($data['details'] ?? []) as $line) {
            $number++;
            if (! is_array($line) || (int) ($line['barcodeable'] ?? 0) !== 1 || ($pieces = (array) ($line['pieces'] ?? [])) === []) {
                continue;
            }
            $stone = (float) ($line['stone_weight'] ?? 0);
            $error = BillStones::pieceError($number, $stone, self::pieceStones($line), array_map(fn ($piece) => is_array($piece) ? ($piece['dgweight'] ?? 0) : 0, $pieces));
            if ($error !== null) {
                throw ValidationException::withMessages(['data.details' => $error]);
            }
        }
    }

    /**
     * The stone weight of each piece of a line (a one-piece line without one takes the line's).
     *
     * @param  array<string, mixed>  $line
     * @return array<int|string, float>
     */
    private static function pieceStones(array $line): array
    {
        return BillStones::pieceWeights(array_map(fn ($piece) => is_array($piece) ? ($piece['dstoneweight'] ?? null) : null, (array) ($line['pieces'] ?? [])), (float) ($line['stone_weight'] ?? 0));
    }

    /**
     * The supplier credit of the save (App\Support\SupplierCredit::guard(), supplier row locked):
     * refused on the form's field when it is more than the supplier's credit or than the bill still
     * owes after its payments, or the credit of another branch / currency.
     */
    private static function guardSupplierCredit(array $data, ?int $billId): void
    {
        $paid = array_reduce((array) ($data['payments'] ?? []), fn (float $c, $p) => $c + BillMath::n(is_array($p) ? ($p['amount'] ?? 0) : 0), 0.0);

        try {
            SupplierCredit::guard(
                (int) $data['party'],
                (int) $data['branch'],
                (int) ($data['currency'] ?? 0),
                (float) ($data['supplier_credit'] ?? 0),
                SupplierCredit::amountOf((int) $data['billtype'], (float) $data['total'], (float) $data['totalmaking'], $data['billhedgetype'] ?? null),
                $paid,
                $billId,
            );
        } catch (SupplierCreditException $e) {
            throw ValidationException::withMessages(['data.supplier_credit' => $e->getMessage()]);
        }
    }

    /**
     * Enter Bill / Enter Bill Wholesale: insert tbl_bill with the next branch number
     * (BillNumber::take()), then the details / barcodes / stock / hedge / payments.
     *
     * @return array{id: int, barcodes: int}
     */
    public static function create(array $data, int $userId): array
    {
        $branch = (int) $data['branch'];

        self::guardSupplierCredit($data, null);
        self::guardPieceStones($data);

        // App\Support\DocumentMetal: a bill is for one metal — the page's (?metal=), else the branch's only metal, else its lines'
        $metal = DocumentMetal::assertForNew($branch, $data['metal_type_id'] ?? null, self::itemIds($data));
        $data['metal_type_id'] = $metal;
        // the supplier is owed the actual purity, the stock takes the item's standard one (App\Support\PurityDifference)
        $data = PurityDifference::onBill($data);

        // legacy posted the number shown at page load and failed on a duplicate; taking it under lock avoids that
        $billId = BillNumber::take($branch);

        DB::table('tbl_bill')->insert([
            'id' => $billId,
            'creator' => $userId,
            'branch' => $branch,
            'metal_type_id' => $metal,
        ] + self::billColumns($data));

        $barcodes = self::insertBody($billId, $data, $userId, $branch);

        recordBillAudit($billId, 'Added', $userId);

        return ['id' => $billId, 'barcodes' => $barcodes];
    }

    /**
     * Edit Bill / Edit Bill Wholesale: reverse the stock effects of the existing details,
     * delete details / VAT payments / hedge rows / payments, update the head row and
     * re-insert everything — in the legacy order.
     *
     * @return array{id: int, barcodes: int}
     */
    public static function update(int $billId, array $data, int $userId): array
    {
        $branch = (int) $data['branch'];
        $before = captureBillState($billId);

        // App\Support\DocumentMetal: the lines stay of the bill's metal, which an edit never changes (a Mixed bill, NULL, keeps today's rules)
        $data['metal_type_id'] = DB::table('tbl_bill')->where('id', $billId)->value('metal_type_id');
        DocumentMetal::assertForEdit($data['metal_type_id'], self::itemIds($data));

        // before the rows are rewritten: the credit available leaves this bill's own effect out
        self::guardSupplierCredit($data, $billId);
        self::guardPieceStones($data);
        $data = PurityDifference::onBill($data, $billId);

        foreach (DB::table('tbl_bill_details')->where('bill_id', $billId)->get() as $rowbilldetail) {
            $rowitemtype = DB::table('tbl_item')->where('id', $rowbilldetail->item_id)->first();

            if (($rowitemtype->barcodeable ?? null) == 1) {
                // pieces already sold / on layaway / on Shopify stay (validateeditanddeletein guard)
                DB::table('tbl_item_barcode')
                    ->where('in_type', self::IN_TYPE)
                    ->where('in_ref_details_id', $rowbilldetail->id)
                    ->where('layaway', 0)
                    ->where('available', 0)
                    ->where('soldtoshopify', 0)
                    ->delete();
            } elseif (($rowitemtype->barcodeable ?? null) == 2) {
                DB::table('tbl_item_nonbarcode')
                    ->where('item_id', $rowbilldetail->item_id)
                    ->where('branch', $rowbilldetail->branch)
                    ->update([
                        'rem_qty' => DB::raw('rem_qty - '.(float) $rowbilldetail->quantity),
                        'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowbilldetail->gweight),
                        'rem_pweight' => DB::raw('rem_pweight - '.PurityDifference::stockWeight($rowbilldetail)),
                    ]);
                // its stones off the stock row too (App\Support\StoneStock)
                BillStones::stockOut($rowbilldetail);
            }
        }

        DB::table('tbl_bill_details')->where('bill_id', $billId)->delete();
        DB::table('tbl_transaction_currency')->where('billidpaidvat', $billId)->delete();
        DB::table('tbl_fix_metal')->where('bill_id', $billId)->delete();
        DB::table('tbl_transaction_currency')->where('billidpaid', $billId)->delete();

        DB::table('tbl_bill')->where('id', $billId)->update(self::billColumns($data, $billId));

        $barcodes = self::insertBody($billId, $data, $userId, $branch);

        recordBillAudit($billId, 'Edited', $userId, $before);

        return ['id' => $billId, 'barcodes' => $barcodes];
    }

    /** @return list<mixed> the item of every line of the form state */
    private static function itemIds(array $data): array
    {
        return array_column(array_filter((array) ($data['details'] ?? []), 'is_array'), 'item_id');
    }

    /** Details, barcodes, non-barcode stock, hedge row and payments. Returns the number of piece rows handled. */
    private static function insertBody(int $billId, array $data, int $userId, int $branch): int
    {
        $pieceRows = 0;

        foreach ((array) $data['details'] as $line) {
            $itemId = (int) ($line['item_id'] ?? 0);

            $detailrow = [
                'bill_id' => $billId,
                'item_id' => $itemId,
                'description' => (string) ($line['description'] ?? ''),
                'purity' => (float) ($line['purity'] ?? 0),
                'quantity' => (float) ($line['quantity'] ?? 0),
                'gweight' => (float) ($line['gweight'] ?? 0),
                'pweight' => (float) ($line['pweight'] ?? 0),
                'unitmaking' => (float) ($line['unitmaking'] ?? 0),
                'totalmaking' => (float) ($line['totalmaking'] ?? 0),
                'subtotal' => (float) ($line['subtotal'] ?? 0),
                'vat' => (float) ($line['vat'] ?? 0),
                'total' => (float) ($line['total'] ?? 0),
                'branch' => $branch,
                // stones (App\Support\Stones), as BillMath::recomputeLine() worked them out
                'stone_weight' => (float) ($line['stone_weight'] ?? 0),
                'stone_rate' => (float) ($line['stone_rate'] ?? 0),
                'stone_value' => (float) ($line['stone_value'] ?? 0),
                // App\Support\PurityDifference::onBill(): the stock at the standard purity, the supplier at the line's
                'standard_purity' => (float) ($line['standard_purity'] ?? 0),
                'purity_diff' => (float) ($line['purity_diff'] ?? 0),
                'purity_diff_value' => (float) ($line['purity_diff_value'] ?? 0),
            ] + TaxCodeOverride::columns($line['tax_code'] ?? null, $line['tax_code_reason'] ?? null);

            try {
                if (filled($line['indetailsid'] ?? null)) {
                    // legacy edit wholesale re-inserted the row with its previous id (kept barcodes point at it)
                    $detailId = (int) $line['indetailsid'];
                    DB::table('tbl_bill_details')->insert(['id' => $detailId] + $detailrow);
                } else {
                    $detailId = DB::table('tbl_bill_details')->insertGetId($detailrow);
                }
            } catch (QueryException) {
                // legacy: a failed detail insert silently skipped the row and its stock
                continue;
            }

            if ((int) ($line['barcodeable'] ?? 0) === 1) {
                $pieceStones = self::pieceStones($line);
                foreach ((array) ($line['pieces'] ?? []) as $pieceKey => $piece) {
                    $pieceRows++;

                    if (($piece['dnotavailable'] ?? '') === 'readonly') {
                        continue; // sold piece: still in tbl_item_barcode, never touched
                    }

                    $barcoderow = [
                        'in_type' => self::IN_TYPE,
                        'in_ref_id' => $billId,
                        'in_ref_details_id' => $detailId,
                        'item_id' => $itemId,
                        'description' => (string) ($line['description'] ?? ''),
                        'purity' => PurityDifference::stockPurity($line),
                        'gweight' => BillMath::n($piece['dgweight'] ?? 0),
                        'gweighttag' => BillMath::n($piece['dgweighttag'] ?? 0),
                        'remarks' => (string) ($piece['dremarks'] ?? ''),
                        'location' => (int) ($piece['dlocation'] ?? 0),
                        'unitmaking' => (float) ($line['unitmaking'] ?? 0),
                        'branch' => $branch,
                        // the pure weight from the net weight, the piece's stones and their cost (App\Support\BillStones)
                    ] + BillStones::pieceColumns($piece['dgweight'] ?? 0, $pieceStones[$pieceKey] ?? 0.0, PurityDifference::stockPurity($line), $line['stone_rate'] ?? 0);

                    try {
                        if (($piece['dbarcode'] ?? 'NEW') !== 'NEW' && filled($piece['did'] ?? null)) {
                            // existing piece keeps its id and barcode
                            DB::table('tbl_item_barcode')->insert(['id' => (int) $piece['did'], 'barcode' => (string) $piece['dbarcode']] + $barcoderow);
                        } else {
                            $barcodeId = DB::table('tbl_item_barcode')->insertGetId($barcoderow);
                            DB::table('tbl_item_barcode')->where('id', $barcodeId)->update(['barcode' => generatebarcode($barcodeId)]);
                        }
                    } catch (QueryException) {
                        // legacy: duplicate id / barcode failed silently
                        continue;
                    }
                }
            } elseif ((int) ($line['barcodeable'] ?? 0) === 2) {
                $count = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->count();

                if ($count == 1) {
                    nonbarcode_blend_rate($itemId, $branch, (float) ($line['gweight'] ?? 0), (float) ($line['unitmaking'] ?? 0));
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $itemId)
                        ->where('branch', $branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty + '.(float) ($line['quantity'] ?? 0)),
                            'rem_gweight' => DB::raw('rem_gweight + '.(float) ($line['gweight'] ?? 0)),
                            'rem_pweight' => DB::raw('rem_pweight + '.PurityDifference::stockWeight($line)),
                        ]);
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $itemId,
                        'rem_qty' => (float) ($line['quantity'] ?? 0),
                        'rem_gweight' => (float) ($line['gweight'] ?? 0),
                        'rem_pweight' => PurityDifference::stockWeight($line),
                        'unitmaking' => (float) ($line['unitmaking'] ?? 0),
                        'branch' => $branch,
                    ]);
                }
                BillStones::stockIn($itemId, $branch, $line['stone_weight'] ?? 0, $line['stone_rate'] ?? 0); // App\Support\StoneStock
            }
        }

        // Hedge turns the bill to the other side at its rate (App\Support\HedgeFixing::type()): an Unfix bill
        // Buys (the supplier is owed its price), a Fix bill Sells as the legacy page did (owed the grams)
        if (HedgeFixing::raises($data['billtype'] ?? null, $data['billhedgetype'] ?? null)) {
            $memo = 'Bill #'.$billId;

            DocumentFixing::raise('bill', [
                'fixingrefnumber' => $memo,
                'metalozrate' => (float) $data['metalozrate'],
                'metalgrate' => (float) $data['metalgrate'],
                'metalexchangerate' => (float) $data['metalexchangerate'],
                'date' => $data['date'],
                'party' => (int) $data['party'],
                'currency' => (int) ($data['currency'] ?? 0),
                'exchangerate' => (float) $data['exchangerate'],
                'memo' => $memo,
                'pweight' => (float) $data['totalpweight'],
                // the bill's rounding is absorbed by the fixing: the supplier keeps the making + VAT exactly
                'amount' => HedgeFixing::amount($data['total'] ?? 0, $data['totalmaking'] ?? 0),
                'branch' => $branch,
                'creator' => $userId,
                'bill_id' => $billId,
            ], (array) $data['details'], $data['billtype'] ?? null,
                // a non-gold bill's fixing at the bill's own metal rate (App\Support\BillMetalRate)
                BillMetalRate::fixingRates($data['metal_type_id'] ?? null, BillMetalRate::forSave($data['metal_type_id'] ?? null, $data[BillMetalRate::INPUT] ?? null)));
        }

        foreach ((array) $data['payments'] as $payment) {
            $memo = 'Paid Bill #'.$billId;

            DB::table('tbl_transaction_currency')->insert([
                'type' => 1,
                'method' => (int) ($payment['method'] ?? 0),
                'date' => $data['date'],
                'party' => (int) $data['party'],
                'currency' => (int) ($data['currency'] ?? 0),
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => (int) ($payment['bank_account'] ?? 0),
                'amount' => BillMath::n($payment['amount'] ?? 0),
                'billidpaid' => $billId,
                'creator' => $userId,
                'branch' => $branch,
            ]);
        }

        return $pieceRows;
    }

    /**
     * Edit page prefill: lines with their item flags, existing pieces and payments
     * (the ported edit controllers' index() + the modal's ajaxfetchbarcodedetails).
     *
     * @return array{details: array<int, array<string, mixed>>, payments: array<int, array<string, mixed>>}
     */
    public static function load(int $billId): array
    {
        $details = [];
        $rows = DB::table('tbl_bill_details')->where('bill_id', $billId)->orderBy('id')->get();
        $standards = PurityDifference::billStandards($rows->pluck('item_id')->all(), $billId);
        foreach ($rows as $row) {
            $item = DB::table('tbl_item')->where('id', $row->item_id)->first();

            $pieces = [];
            $tid = 0;
            if (($item->barcodeable ?? null) == 1) {
                $barcodes = DB::table('tbl_item_barcode')
                    ->where('in_type', self::IN_TYPE)
                    ->where('in_ref_id', $billId)
                    ->where('in_ref_details_id', $row->id)
                    ->orderBy('id')
                    ->get();

                foreach ($barcodes as $b) {
                    $sold = ! ((int) $b->available === 0 && (int) $b->layaway === 0 && (int) $b->soldtoshopify === 0);
                    $tid += $sold ? 1 : 0;
                    $pieces[] = [
                        'did' => (int) $b->id,
                        'dbarcode' => (string) $b->barcode,
                        'dgweight' => (float) $b->gweight,
                        'dgweighttag' => (float) $b->gweighttag,
                        'dremarks' => (string) $b->remarks,
                        'dlocation' => (int) $b->location,
                        'dstoneweight' => (float) $b->stone_weight,
                        'dnotavailable' => $sold ? 'readonly' : '',
                    ];
                }
                // legacy modal: max(existing, quantity) rows
                while (count($pieces) < (int) $row->quantity) {
                    $pieces[] = BillForm::blankPiece();
                }
            }

            $details[] = [
                'item_id' => (int) $row->item_id,
                'description' => (string) $row->description,
                'purity' => (float) $row->purity,
                'standard_purity' => $standards[(int) $row->item_id] ?? 0.0, // what a save would hold the stock at
                'quantity' => (int) $row->quantity,
                'gweight' => (float) $row->gweight,
                'pweight' => (float) $row->pweight,
                'unitmaking' => (float) $row->unitmaking,
                'totalmaking' => (float) $row->totalmaking,
                'subtotal' => (float) $row->subtotal,
                'vat' => (float) $row->vat,
                'total' => (float) $row->total,
                'stone_weight' => (float) $row->stone_weight,
                'stone_rate' => (float) $row->stone_rate,
                'stone_value' => (float) $row->stone_value,
                'taxable' => (int) ($item->taxable ?? 0),
                // not stored on the line: the karat comes back from the item, for KaratPricing
                'karat' => (string) ($item->karat ?? ''),
                'barcodeable' => (int) ($item->barcodeable ?? 0),
                'indetailsid' => (int) $row->id,
                // FTA plan R1.1: a tax code a user chose stays on the line
                'tax_code' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code : null,
                'tax_code_reason' => (int) ($row->vat_code_override ?? 0) === 1 ? (string) $row->vat_code_reason : null,
                'tid' => $tid,
                'pieces' => $pieces,
            ];
        }

        $payments = DB::table('tbl_transaction_currency')->where('billidpaid', $billId)->orderBy('id')->get()
            ->map(fn ($p) => ['method' => (int) $p->method, 'bank_account' => (int) $p->bank_account, 'amount' => (float) $p->amount])
            ->all();

        return ['details' => $details, 'payments' => $payments];
    }
}
