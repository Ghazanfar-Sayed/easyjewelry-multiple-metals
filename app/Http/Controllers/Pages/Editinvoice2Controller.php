<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\InvoiceMath;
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
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Port of editinvoice2.php — "Metal Sales" edit invoice (variant 2 — legacy file is byte-identical to editinvoice1.php). */
class Editinvoice2Controller extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();

        if (! $roweditinvoice) {
            return redirect('/');
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $editinvoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', $id)->get();

        $editpaymentdetails = DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->get();

        // App\Support\DocumentMetal: only the items of the invoice's metal are offered (a Mixed invoice: every traded metal)
        $availableitems = $this->getavailableitemseditinvoice($id, $branch, DocumentMetal::stored($roweditinvoice->metal_type_id ?? null));

        return view('pages.editinvoice2', [
            'id' => $id,
            'pagebranch' => $branch,
            'roweditinvoice' => $roweditinvoice,
            'editinvoicedetails' => $editinvoicedetails,
            'editpaymentdetails' => $editpaymentdetails,
            'availableitems' => $availableitems,
        ] + EditinvoiceController::invoiceMetalVars($roweditinvoice));
    }

    /**
     * Port of the page-local getavailableitemseditinvoice($pdo, $id, $branch); $metal (added): only the barcodes /
     * non-barcode items of the invoice's metal (App\Support\DocumentMetal; null = Mixed, no filter).
     */
    private function getavailableitemseditinvoice(int $id, int|string|null $branch, ?int $metal = null): string
    {
        $output = '';

        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditinvoicedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        $selectavailablebarcodes = DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)->where('branch', (int) $branch)->when(Metal::tradedItemIds($branch), fn ($q, $ids) => $q->whereIn('item_id', $ids))->when($metal !== null, fn ($q) => DocumentMetal::whereLineItems($q, $metal))->get();

        foreach ($selectavailablebarcodes as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DocumentMetal::whereItems(Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch), $metal)->get() as $rownonbarcode) {
            $output .= '<option value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }

    /**
     * The legacy handler wrote edited_at to every table; tbl_invoice_details,
     * tbl_item_barcode and tbl_item_nonbarcode have no such column in the
     * current schema (the legacy statements failed silently). Only add the
     * column when it exists.
     */
    private function withEditedAt(string $table, array $data, string $timestamp): array
    {
        static $cache = [];

        if (! array_key_exists($table, $cache)) {
            $cache[$table] = Schema::hasColumn($table, 'edited_at');
        }

        if ($cache[$table]) {
            $data['edited_at'] = $timestamp;
        }

        return $data;
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();

        if (! $roweditinvoice) {
            return redirect('/');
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
        // FTA plan R1.1: this page has no "Line tax codes" control, but its save re-creates the lines:
        // each line keeps the tax code a user chose for it (an override that no line takes is dropped
        // and the audit log says so)
        TaxCodeOverride::keepExisting($request, 'invoice', $id, (int) $request->input('invoicetax') === 1);
        ClassicInvoiceInput::normalize($request, InvoiceMath::RETAIL, 'exchangerateeditinvoice', $invoicemetal, NoGoldValue::stored($roweditinvoice));

        $vat_rate = (float) cfg('vat_rate');
        $userid = Legacy::userId();

        $invoiceAuditBefore = captureInvoiceState($id);

        $current_timestamp = date('Y-m-d H:i:s');

        $date = todbdate($request->input('date'));
        $editinvoicebranch = (int) $request->input('editinvoicebranch');

        $producttotalmaking = (array) $request->input('producttotalmaking', []);
        $subtotalmaking = array_sum(array_map('floatval', $producttotalmaking));

        $totalmaking = $subtotalmaking;
        if ((int) $request->input('invoicetax') == 1) {
            $totalmaking = $totalmaking * (1 + ($vat_rate / 100));
        }
        // an Unfix document's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        $totalmaking = MakingVat::fromRequest($request, 'invoicetype', 'invoicetax', (float) $subtotalmaking, (float) $totalmaking);

        $invoice_id = $id;

        try {
            DB::transaction(function () use ($invoicemetal, $invoicemetalrate, $request, $id, $invoice_id, $branch, $userid, $current_timestamp, $date, $editinvoicebranch, $subtotalmaking, $totalmaking, $producttotalmaking, $roweditinvoice) {

                foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $rowinvoicedetail) {

                    $rowitembarcodeable = DB::table('tbl_item')->where('id', $rowinvoicedetail->item_id)->first();

                    if ((int) ($rowitembarcodeable->barcodeable ?? 0) == 1) {

                        $zero = 0;

                        DB::table('tbl_item_barcode')->where('id', $rowinvoicedetail->item_details_id)->update($this->withEditedAt('tbl_item_barcode', [
                            'out_type' => $zero,
                            'out_ref_id' => $zero,
                            'out_ref_details_id' => $zero,
                            'available' => $zero,
                        ], $current_timestamp));

                    } elseif ((int) ($rowitembarcodeable->barcodeable ?? 0) == 2) {

                        // back at the rate it left at: the line's making is what the customer was charged, not what the stock cost, so the rate is left alone (nonbarcode_blend_rate())
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $rowinvoicedetail->item_id)
                            ->where('branch', $rowinvoicedetail->branch)
                            ->update($this->withEditedAt('tbl_item_nonbarcode', [
                                'rem_qty' => DB::raw('rem_qty + '.(float) $rowinvoicedetail->quantity),
                                'rem_gweight' => DB::raw('rem_gweight + '.(float) $rowinvoicedetail->gweight),
                                'rem_pweight' => DB::raw('rem_pweight + '.(float) $rowinvoicedetail->pweight),
                            ], $current_timestamp));
                        // and its stones (App\Support\StoneStock)
                        StoneStock::back((int) $rowinvoicedetail->item_id, (int) $rowinvoicedetail->branch, (float) $rowinvoicedetail->stone_weight, (float) $rowinvoicedetail->stone_rate);
                    }
                }

                DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();

                DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();

                DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();

                DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();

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
                    'date' => $date,
                    // FTA plan R1.3: the date of supply (null: the invoice date)
                    'supply_date' => ClassicInvoiceInput::supplyDate($request, $date),
                    // E-invoicing W0: the payment due date (blank = date + payment terms)
                    'due_date' => EInvoiceSettings::dueDate($request->input('due_date'), $date),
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
                    'edited_at' => $current_timestamp,
                ]);

                $item_id = (array) $request->input('item_id', []);
                $productdetailsid = (array) $request->input('productdetailsid', []);
                $productdesc = (array) $request->input('productdesc', []);
                $productpurity = (array) $request->input('productpurity', []);
                $productqty = (array) $request->input('productqty', []);
                $productgweight = (array) $request->input('productgweight', []);
                $productpweight = (array) $request->input('productpweight', []);
                $productunitmaking = (array) $request->input('productunitmaking', []);
                $productsubtotal = (array) $request->input('productsubtotal', []);
                $productvat = (array) $request->input('productvat', []);
                $producttotal = (array) $request->input('producttotal', []);
                $productbarcodeable = (array) $request->input('productbarcodeable', []);

                for ($i = 0; $i < count($item_id); $i++) {

                    $detailsId = DB::table('tbl_invoice_details')->insertGetId($this->withEditedAt('tbl_invoice_details', [
                        'invoice_id' => $id,
                        'item_id' => (int) ($item_id[$i] ?? 0),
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
                    ] + ClassicInvoiceInput::stoneColumns($request, $i) + TaxCodeOverride::columnsFromRequest($request, $i), $current_timestamp)); // FTA plan R1.1: the line's override, kept

                    if ((int) ($productbarcodeable[$i] ?? 0) == 1) {

                        $out_type = 2;

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update($this->withEditedAt('tbl_item_barcode', [
                            'out_type' => $out_type,
                            'out_ref_id' => $id,
                            'out_ref_details_id' => $detailsId,
                        ], $current_timestamp));

                        DB::table('tbl_item_barcode')->where('id', (int) ($productdetailsid[$i] ?? 0))->update($this->withEditedAt('tbl_item_barcode', [
                            'available' => 1,
                        ], $current_timestamp));

                    } elseif ((int) ($productbarcodeable[$i] ?? 0) == 2) {

                        $checkcount = DB::table('tbl_item_nonbarcode')
                            ->where('item_id', (int) ($item_id[$i] ?? 0))
                            ->where('branch', $editinvoicebranch)
                            ->count();

                        if ($checkcount == 1) {

                            DB::table('tbl_item_nonbarcode')
                                ->where('item_id', (int) ($item_id[$i] ?? 0))
                                ->where('branch', $editinvoicebranch)
                                ->update($this->withEditedAt('tbl_item_nonbarcode', [
                                    'rem_qty' => DB::raw('rem_qty - '.(float) ($productqty[$i] ?? 0)),
                                    'rem_gweight' => DB::raw('rem_gweight - '.(float) ($productgweight[$i] ?? 0)),
                                    'rem_pweight' => DB::raw('rem_pweight - '.(float) ($productpweight[$i] ?? 0)),
                                ], $current_timestamp));

                        } else {
                            $productqtyneg = -1 * (float) ($productqty[$i] ?? 0);
                            $productgweightneg = -1 * (float) ($productgweight[$i] ?? 0);
                            $productpweightneg = -1 * (float) ($productpweight[$i] ?? 0);

                            DB::table('tbl_item_nonbarcode')->insert($this->withEditedAt('tbl_item_nonbarcode', [
                                'item_id' => (int) ($item_id[$i] ?? 0),
                                'rem_qty' => $productqtyneg,
                                'rem_gweight' => $productgweightneg,
                                'rem_pweight' => $productpweightneg,
                                'unitmaking' => fetchnonbarcodemakingrate((int) ($item_id[$i] ?? 0), $editinvoicebranch),
                                'branch' => $editinvoicebranch,
                            ], $current_timestamp));
                        }
                        // the stones sold leave the non-barcode stock at its average cost (App\Support\StoneStock)
                        StoneStock::out((int) ($item_id[$i] ?? 0), (int) $editinvoicebranch, ClassicInvoiceInput::stoneColumns($request, $i)['stone_weight']);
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
                        'date' => $date,
                        'party' => (int) $request->input('party'),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateeditinvoice'),
                        'memo' => $memo,
                        'pweight' => (float) $request->input('totalpweightshow'),
                        'amount' => $amount,
                        'branch' => $editinvoicebranch,
                        'creator' => $userid,
                        'invoice_id' => $invoice_id,
                        'edited_at' => $current_timestamp,
                    ], DocumentFixing::requestLines($request), $request->input('invoicetype'),
                        // a non-gold invoice's fixing at its own metal rate (App\Support\InvoiceMetalRate)
                        InvoiceMetalRate::fixingRates($invoicemetal, $invoicemetalrate));
                }

                $paymentmethod = (array) $request->input('paymentmethod', []);
                $paymentbank = (array) $request->input('paymentbank', []);
                $paymentamount = (array) $request->input('paymentamount', []);

                if (count($paymentmethod) > 0) {

                    for ($i = 0; $i < count($paymentmethod); $i++) {

                        $one = 1;
                        $two = 2;
                        $memo = 'Paid Invoice #'.$invoice_id;

                        DB::table('tbl_transaction_currency')->insert([
                            'type' => $two,
                            'method' => (int) ($paymentmethod[$i] ?? 0),
                            'date' => $date,
                            'party' => (int) $request->input('party'),
                            'currency' => (int) $request->input('currency'),
                            'memo' => $memo,
                            'transactionrefnumber' => $memo,
                            'bank_account' => (int) ($paymentbank[$i] ?? 0),
                            'amount' => (float) ($paymentamount[$i] ?? 0),
                            'invoiceidpaid' => $invoice_id,
                            'creator' => $userid,
                            'branch' => (int) $branch,
                            'edited_at' => $current_timestamp,
                        ]);
                    }
                }
            });
        } catch (QueryException $e) {
            return swal_redirect('Please try again !', 'Could not save the invoice');
        }

        recordInvoiceAudit($invoice_id, 'Edited', $userid, $invoiceAuditBefore);

        HedgeVoucherMessage::storeFromRequest('tbl_invoice', $invoice_id, $request); // the hedge voucher message only

        return redirect('/invoice?id='.$invoice_id);
    }
}
