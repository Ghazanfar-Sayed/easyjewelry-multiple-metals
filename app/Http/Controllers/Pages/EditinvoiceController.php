<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\BranchStockPullException;
use App\Filament\Support\InvoiceMath;
use App\Services\BranchStockPull;
use App\Support\ClassicInvoiceInput;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\InvoiceMetalRate;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\Metal;
use App\Support\NoGoldValue;
use App\Support\StoneStock;
use App\Support\TaxCodeOverride;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of editinvoice.php — edit a metal sales invoice.
 * The legacy page ran `SET time_zone = '+04:00'`; the Laravel MySQL connection
 * already sets that timezone (config/database.php).
 */
class EditinvoiceController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        if (! $roweditinvoice) {
            abort(404);
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $details = [];
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditinvoicedetails->item_id)->first();
            $details[] = [
                'row' => $roweditinvoicedetails,
                'taxable' => $rowitembarcodeable->taxable ?? '',
                'barcodeable' => $rowitembarcodeable->barcodeable ?? '',
            ];
        }

        $payments = DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->get();

        // App\Support\DocumentMetal: only the items of the invoice's metal are offered (a Mixed invoice: every traded metal)
        $availableitems = $this->getavailableitemseditinvoice($id, $branch, DocumentMetal::stored($roweditinvoice->metal_type_id ?? null));

        return view('pages.editinvoice', compact('id', 'roweditinvoice', 'branch', 'details', 'payments', 'availableitems', 'sessionbranch') + self::invoiceMetalVars($roweditinvoice));
    }

    /**
     * The invoice's metal for the edit / view pages (App\Support\DocumentMetal): `invoicemetal` (int|null — null =
     * Mixed, an old invoice of several metals), `invoicemetalneeded` (always false: an edit never changes the metal),
     * `invoicemetallabel`, `invoicemetaloptions` (id => name of the branch's metals) and `invoicemetalrate` (a non-gold
     * invoice's metal rate, its stored one else its metal's Metal Types rate: App\Support\InvoiceMetalRate; null on
     * Gold / Mixed). Shared by editinvoice1 / editinvoice2 / viewinvoice / viewinvoice1.
     *
     * @return array{invoicemetal: int|null, invoicemetalneeded: bool, invoicemetallabel: string, invoicemetaloptions: array<int, string>, invoicemetalrate: float|null}
     */
    public static function invoiceMetalVars(object $roweditinvoice): array
    {
        return [
            'invoicemetal' => DocumentMetal::stored($roweditinvoice->metal_type_id ?? null),
            'invoicemetalneeded' => false,
            'invoicemetallabel' => DocumentMetal::label($roweditinvoice->metal_type_id ?? null),
            'invoicemetaloptions' => DocumentMetal::choices($roweditinvoice->branch ?? null),
            'invoicemetalrate' => InvoiceMetalRate::of($roweditinvoice),
        ];
    }

    /** Legacy isset($_POST['saveeditinvoice']) block. */
    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        if (! $roweditinvoice) {
            abort(404);
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        if (! $request->has('saveeditinvoice')) {
            return back();
        }

        // App\Support\DocumentMetal: the lines must be of the invoice's metal, which an edit never changes (a Mixed
        // invoice — NULL, lines of several metals from before the rule — keeps today's rules); a non-gold one is priced
        // at its own metal rate (posted as metal_rate, App\Support\InvoiceMetalRate)
        [$invoicemetal, $invoicemetalrate, $metalError] = ClassicInvoiceInput::metal($request, $branch, $roweditinvoice);
        if ($metalError !== null) {
            return swal_redirect('Please try again !', $metalError)->withInput();
        }
        // FTA plan F19: the post is checked, then its lines and totals are worked out again on the
        // server (App\Support\ClassicInvoiceInput) — the VAT never comes from the browser
        if (($inputError = ClassicInvoiceInput::error($request, 'exchangerateeditinvoice', false, $invoicemetal)) !== null) {
            return swal_redirect('Please try again !', $inputError)->withInput();
        }
        ClassicInvoiceInput::normalize($request, InvoiceMath::RETAIL, 'exchangerateeditinvoice', $invoicemetal, NoGoldValue::stored($roweditinvoice));

        $userId = Legacy::userId();
        $vat_rate = (float) cfg('vat_rate');
        $invoiceDate = todbdate($request->input('date'));

        $itemIds = (array) $request->input('item_id', []);
        $productdetailsid = (array) $request->input('productdetailsid', []);
        $productdesc = (array) $request->input('productdesc', []);
        $productpurity = (array) $request->input('productpurity', []);
        $productqty = (array) $request->input('productqty', []);
        $productgweight = (array) $request->input('productgweight', []);
        $productpweight = (array) $request->input('productpweight', []);
        $productunitmaking = (array) $request->input('productunitmaking', []);
        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $productsubtotal = (array) $request->input('productsubtotal', []);
        $productvat = (array) $request->input('productvat', []);
        $producttotal = (array) $request->input('producttotal', []);
        $productbarcodeable = (array) $request->input('productbarcodeable', []);

        $paymentmethod = (array) $request->input('paymentmethod', []);
        $paymentbank = (array) $request->input('paymentbank', []);
        $paymentamount = (array) $request->input('paymentamount', []);

        $editinvoicebranch = $request->input('editinvoicebranch');

        // PORT-ERA ADDITION: barcodes of another branch (picked "… · transfer on save") are transferred
        // to the invoice's branch with the edit, once the user agreed on the page (transferbarcodes)
        $foreign = BranchStockPull::foreign(array_filter($productdetailsid, fn ($id, $i) => ($productbarcodeable[$i] ?? null) == 1, ARRAY_FILTER_USE_BOTH), $branch);
        if ($foreign !== [] && ! $request->boolean('transferbarcodes')) {
            return swal_redirect(BranchStockPullException::TITLE, 'Not in this branch: '.BranchStockPull::summary($foreign).'. Save again and agree to transfer them.');
        }

        // a BranchStockPullException rolls everything back and renders as a SweetAlert
        DB::transaction(function () use ($invoicemetal, $invoicemetalrate,
            $request, $id, $branch, $userId, $vat_rate, $invoiceDate,
            $itemIds, $productdetailsid, $productdesc, $productpurity, $productqty, $productgweight, $productpweight,
            $productunitmaking, $producttotalmaking, $productsubtotal, $productvat, $producttotal, $productbarcodeable,
            $paymentmethod, $paymentbank, $paymentamount, $editinvoicebranch, $foreign, $roweditinvoice) {
            $invoiceAuditBefore = captureInvoiceState($id);

            // Put the previously sold items back in stock.
            foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $rowinvoicedetail) {
                $rowitembarcodeable = DB::table('tbl_item')->where('id', $rowinvoicedetail->item_id)->first();

                if (($rowitembarcodeable->barcodeable ?? null) == 1) {
                    DB::table('tbl_item_barcode')->where('id', $rowinvoicedetail->item_details_id)->update([
                        'out_type' => 0,
                        'out_ref_id' => 0,
                        'out_ref_details_id' => 0,
                        'available' => 0,
                    ]);
                } elseif (($rowitembarcodeable->barcodeable ?? null) == 2) {
                    // back at the rate it left at: the line's making is what the customer was charged, not what the stock cost, so the rate is left alone (nonbarcode_blend_rate())
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [(float) $rowinvoicedetail->quantity, (float) $rowinvoicedetail->gweight, (float) $rowinvoicedetail->pweight, $rowinvoicedetail->item_id, $rowinvoicedetail->branch]
                    );
                    // and its stones (App\Support\StoneStock)
                    StoneStock::back((int) $rowinvoicedetail->item_id, (int) $rowinvoicedetail->branch, (float) $rowinvoicedetail->stone_weight, (float) $rowinvoicedetail->stone_rate);
                }
            }

            DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();
            DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();

            $subtotalmaking = array_sum($producttotalmaking);
            $totalmaking = $subtotalmaking;
            if ($request->input('invoicetax') == 1) {
                $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
            }
            // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
            // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
            $totalmaking = MakingVat::fromRequest($request, 'invoicetype', 'invoicetax', (float) $subtotalmaking, (float) $totalmaking);

            // Casts: ConvertEmptyStringsToNull turns a blank optional field (Invoice Ref, Rounding,
            // Credit) into NULL, which these NOT NULL columns reject; legacy stored '' / 0 instead.
            DB::table('tbl_invoice')->where('id', $id)->update([
                'invoicetype' => (int) $request->input('invoicetype'),
                'invoicehedgetype' => (int) $request->input('invoicehedgetype'),
                NoGoldValue::FIELD => NoGoldValue::forSave(NoGoldValue::stored($roweditinvoice), $request->input('invoicetype'), $request->input('invoicehedgetype')), // App\Support\NoGoldValue
                'invoicetax' => (int) $request->input('invoicetax'),
                'invoicerefnumber' => (string) $request->input('invoicerefnumber'),
                'metalozrate' => (float) $request->input('metalozrate'),
                'metalgrate' => (float) $request->input('metalgrate'),
                'metalexchangerate' => (float) $request->input('metalexchangerate'),
                InvoiceMetalRate::INPUT => $invoicemetalrate, // App\Support\InvoiceMetalRate (NULL on a Gold / Mixed invoice)
                'date' => $invoiceDate,
                // FTA plan R1.3: the date of supply (null: the invoice date)
                'supply_date' => ClassicInvoiceInput::supplyDate($request, $invoiceDate),
                // E-invoicing W0: the payment due date (blank = date + payment terms)
                'due_date' => EInvoiceSettings::dueDate($request->input('due_date'), $invoiceDate),
                'party' => (int) $request->input('party'),
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateeditinvoice'),
                'totalquantity' => (float) $request->input('totalquantityshow'),
                'totalgweight' => (float) $request->input('totalgweightshow'),
                'totalpweight' => (float) $request->input('totalpweightshow'),
                ...ClassicInvoiceInput::stoneTotals($request), // stones (App\Support\Stones): totalstoneweight / totalstonevalue
                'subtotalmaking' => $subtotalmaking,
                'totalmaking' => $totalmaking,
                'subtotal' => (float) $request->input('subtotalamountshow'),
                'vat' => (float) $request->input('vatamountshow'),
                'roundoff' => (float) $request->input('roundingamount'),
                'total' => (float) $request->input('totalamountshow'),
                'credit' => (float) $request->input('credit'),
                'salesman' => (int) $request->input('invoicesalesman'),
            ]);

            $invoice_id = $id;

            if ($foreign !== []) {
                $moved = BranchStockPull::pullMany(array_keys($foreign), (int) $branch, $invoiceDate);
                foreach ($productdetailsid as $i => $detailsid) {
                    if (($productbarcodeable[$i] ?? null) == 1 && isset($moved[(int) $detailsid])) {
                        $productdetailsid[$i] = $moved[(int) $detailsid];
                    }
                }
            }

            for ($i = 0; $i < count($itemIds); $i++) {
                $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                    'invoice_id' => $id,
                    'item_id' => (int) ($itemIds[$i] ?? 0),
                    'item_details_id' => (int) ($productdetailsid[$i] ?? 0),
                    'description' => (string) ($productdesc[$i] ?? ''),
                    'purity' => (float) ($productpurity[$i] ?? 0),
                    'quantity' => (float) ($productqty[$i] ?? 0),
                    'gweight' => (float) ($productgweight[$i] ?? 0),
                    'pweight' => (float) ($productpweight[$i] ?? 0),
                    'unitmaking' => (float) ($productunitmaking[$i] ?? 0),
                    'totalmaking' => (float) ($producttotalmaking[$i] ?? 0),
                    'subtotal' => (float) ($productsubtotal[$i] ?? 0),
                    'vat' => (float) ($productvat[$i] ?? 0),
                    'total' => (float) ($producttotal[$i] ?? 0),
                    'branch' => $editinvoicebranch,
                ] + ClassicInvoiceInput::stoneColumns($request, $i) + TaxCodeOverride::columnsFromRequest($request, $i)); // FTA plan R1.1: a tax code chosen for the line

                if (($productbarcodeable[$i] ?? null) == 1) {
                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update([
                        'out_type' => 2,
                        'out_ref_id' => $id,
                        'out_ref_details_id' => $detailsId,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $productdetailsid[$i] ?? null)->update(['available' => 1]);
                } elseif (($productbarcodeable[$i] ?? null) == 2) {
                    $selectcheck = DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $itemIds[$i] ?? null)
                        ->where('branch', $editinvoicebranch)
                        ->count();

                    if ($selectcheck == 1) {
                        DB::update(
                            'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                            [(float) ($productqty[$i] ?? 0), (float) ($productgweight[$i] ?? 0), (float) ($productpweight[$i] ?? 0), $itemIds[$i] ?? null, $editinvoicebranch]
                        );
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $itemIds[$i] ?? null,
                            'rem_qty' => -1 * (float) ($productqty[$i] ?? 0),
                            'rem_gweight' => -1 * (float) ($productgweight[$i] ?? 0),
                            'rem_pweight' => -1 * (float) ($productpweight[$i] ?? 0),
                            'unitmaking' => fetchnonbarcodemakingrate((int) ($itemIds[$i] ?? 0), $editinvoicebranch),
                            'branch' => $editinvoicebranch,
                        ]);
                    }
                    // the stones sold leave the non-barcode stock at its average cost (App\Support\StoneStock)
                    StoneStock::out((int) ($itemIds[$i] ?? 0), (int) $editinvoicebranch, ClassicInvoiceInput::stoneColumns($request, $i)['stone_weight']);
                }
            }

            // Hedge turns the invoice to the other side at its rate (App\Support\HedgeFixing::type()): an Unfix
            // invoice Sells (the customer owes its price), a Fix one Buys as the legacy page did (owes the grams)
            if (HedgeFixing::raises($request->input('invoicetype'), $request->input('invoicehedgetype'))) {
                // the document's rounding is absorbed by the fixing: the party keeps the making + VAT exactly (App\Support\HedgeFixing::amount())
                $amount = HedgeFixing::amount($request->input('totalamountshow', 0), $totalmaking);
                $memo = 'Invoice #'.$invoice_id;

                DocumentFixing::raise('invoice', [
                    'fixingrefnumber' => $memo,
                    'metalozrate' => (float) $request->input('metalozrate'),
                    'metalgrate' => (float) $request->input('metalgrate'),
                    'metalexchangerate' => (float) $request->input('metalexchangerate'),
                    'date' => $invoiceDate,
                    'party' => (int) $request->input('party'),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateeditinvoice'),
                    'memo' => $memo,
                    'pweight' => (float) $request->input('totalpweightshow'),
                    'amount' => $amount,
                    'branch' => $editinvoicebranch,
                    'creator' => $userId,
                    'invoice_id' => $invoice_id,
                ], DocumentFixing::requestLines($request), $request->input('invoicetype'),
                    // a non-gold invoice's fixing at its own metal rate (App\Support\InvoiceMetalRate)
                    InvoiceMetalRate::fixingRates($invoicemetal, $invoicemetalrate));
            }

            if (count($paymentmethod) > 0) {
                for ($i = 0; $i < count($paymentmethod); $i++) {
                    $memo = 'Paid Invoice #'.$invoice_id;

                    DB::table('tbl_transaction_currency')->insert([
                        'type' => 2,
                        'method' => (int) ($paymentmethod[$i] ?? 0),
                        'date' => $invoiceDate,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'memo' => $memo,
                        'transactionrefnumber' => $memo,
                        'bank_account' => (int) ($paymentbank[$i] ?? 0),
                        'amount' => (float) ($paymentamount[$i] ?? 0),
                        'invoiceidpaid' => $invoice_id,
                        'creator' => $userId,
                        'branch' => $branch,
                    ]);
                }
            }

            recordInvoiceAudit($invoice_id, 'Edited', $userId, $invoiceAuditBefore);
        });

        HedgeVoucherMessage::storeFromRequest('tbl_invoice', $id, $request); // the hedge voucher message only

        return redirect('/invoice?id='.$id);
    }

    /**
     * Legacy getavailableitemseditinvoice($pdo,$id,$branch) defined inside editinvoice.php; $metal (added): only
     * the barcodes / non-barcode items of the invoice's metal (App\Support\DocumentMetal; null = Mixed, no filter).
     */
    private function getavailableitemseditinvoice($id, $branch, ?int $metal = null): string
    {
        $output = '';

        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditinvoicedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        $selectavailablebarcodes = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)
            ->where('available', 0)
            ->where('branch', $branch)
            ->when(Metal::tradedItemIds($branch), fn ($q, $ids) => $q->whereIn('item_id', $ids))
            ->when($metal !== null, fn ($q) => DocumentMetal::whereLineItems($q, $metal))
            ->get();

        foreach ($selectavailablebarcodes as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch), $metal)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
