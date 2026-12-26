<?php

namespace App\Http\Controllers\Print;

use App\Support\InvoiceTemplate;
use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/invoice/{id} — the Filament URL of the legacy invoice print files.
 *
 *   ?layout=1  -> invoice1.php (A5 variant with the payment breakdown)
 *   ?layout=2  -> invoice2.php (variant with the return conditions + memo)
 *   ?layout=wholesale -> the wholesale sheet (weights + making breakdown, Debited/Credited in words);
 *                        the toolbar of each sheet switches to the other one
 *   (default)  -> invoice.php  (tax invoice + KYC page, the "retail" sheet)
 *   ?format=rcm -> the RCM (reverse charge) sheet, with the hedging as page 2 (App\Support\RcmPrint)
 *   ?type=2    -> a sales return: redirects to its (Tax) Credit Note (ReturnNoteController)
 *   ?to=1      -> the legacy "T" flag (never printed; the newer invoice.php dropped its button)
 *
 * Data logic copied from app/Http/Controllers/Pages/{Invoice,Invoice1,Invoice2}Controller.
 */
class InvoiceController extends PrintController
{
    public function show(Request $request, int $id)
    {
        $type = $request->query('type');
        $layout = (string) $request->query('layout', '');
        $to = $request->query('to') == 1 ? 1 : 0;
        // ?template=off always prints the built-in sheet, whatever the designer holds.
        $builtin = $request->query('template') === 'off';

        // a sales return prints as a (Tax) Credit Note
        if ($type == 2) {
            return redirect()->route('admin.print.credit-note', ['id' => $id] + TaxInvoice::formatParams());
        }

        $rowinvoice = DB::table('tbl_invoice')->where('id', $id)->first();

        if (! $rowinvoice) {
            abort(404);
        }

        $branch = $rowinvoice->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        // invoice.php / invoice1.php / invoice2.php
        $this->guard('invoice.print', $rowinvoice);

        recordInvoiceAudit($rowinvoice->id, 'Printed', Legacy::userId());
        view()->share('voidStamp', VoidedDocument::info('invoice', $id)); // FTA plan R1.6

        if (RcmPrint::requested()) {
            return RcmPrint::view('invoice', $rowinvoice, route('filament.admin.resources.invoices.index'));
        }

        $method = $this->invoiceMethod($rowinvoice);
        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $invoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', $id)->get();
        $typeuf = ($rowinvoice->invoicetype ?? null) == 2 ? 'Sales Voucher Fix' : 'Sales Voucher Unfix';
        $shortcut = ($rowinvoice->invoicetype ?? null) == 2 ? 'MSF' : 'MSU';

        $backUrl = route('filament.admin.resources.invoices.index');

        $shared = compact('id', 'type', 'to', 'rowinvoice', 'branch', 'method', 'rowparty', 'rowbranch',
            'typeuf', 'shortcut', 'backUrl');

        if ($layout === '1') {
            return view('print.invoice1', $shared + $this->layout1Data($rowinvoice, $invoicedetails));
        }

        if ($layout === '2') {
            return view('print.invoice2', $shared + $this->weightedRows($invoicedetails));
        }

        if ($layout === 'wholesale') {
            $data = $shared + $this->wholesaleData($rowinvoice, $invoicedetails);

            // Settings > Invoice Templates: the user's own sheet, or the built-in one.
            return ! $builtin && InvoiceTemplate::enabled('wholesale')
                ? view('print.template.sheet', $data + InvoiceTemplate::viewData('wholesale'))
                : view('print.invoice-wholesale', $data);
        }

        $data = $shared + $this->defaultData($rowinvoice, $invoicedetails, $branch);

        return ! $builtin && InvoiceTemplate::enabled('retail')
            ? view('print.template.sheet', $data + InvoiceTemplate::viewData('retail'))
            : view('print.invoice', $data);
    }

    /**
     * The wholesale sheet: the detail rows exactly as stored (no barcode weight lookup — the
     * sheet prints the line's own gross / pure weight and making), the due date of the invoice
     * term and the "amount in words" formatter.
     */
    protected function wholesaleData(object $rowinvoice, $invoicedetails): array
    {
        return [
            'invoicedetails' => $invoicedetails,
            'duedatecalc' => $this->dueDate($rowinvoice->date, $rowinvoice->invoiceterm ?? null),
            'fmt' => PrintLocale::spellout(),
            // the company stamp of the retail sheet: assets/logo.png unless Settings > General holds one
            'stamppath' => 'logo',
        ];
    }

    /**
     * invoice.php: item rows, the (never used) filler rows and $totalgweight. The newer
     * invoice.php falls back to the line weight when the barcode is gone, prints no karat
     * when the item is gone, and always stamps with assets/logo.png.
     */
    protected function defaultData(object $rowinvoice, $invoicedetails, int|string|null $branch): array
    {
        $data = $this->weightedRows($invoicedetails, missingRowGuards: true);

        // Legacy: $totalrow = 0, so the filler loop only ever adds a row to an empty table.
        $count = count($invoicedetails);
        $totalrow = 0;
        $fillerrows = 0;
        while ($count <= $totalrow) {
            $count++;
            $fillerrows++;
        }

        return $data + [
            'fillerrows' => $fillerrows,
            'stamppath' => 'logo',
        ];
    }

    /**
     * The shared invoice.php / invoice2.php loop: rows with gweight 0 print "-" for
     * karat and weight, barcode items take their weight from tbl_item_barcode.gweighttag.
     */
    protected function weightedRows($invoicedetails, bool $missingRowGuards = false): array
    {
        $rows = [];
        $totalgweight = 0;

        foreach ($invoicedetails as $rowinvoicedetails) {
            if ((float) $rowinvoicedetails->gweight == 0) {
                $rows[] = [
                    'noweight' => true,
                    'quantity' => (float) $rowinvoicedetails->quantity == 0 ? '-' : $rowinvoicedetails->quantity,
                    'description' => $rowinvoicedetails->description,
                    'total' => $rowinvoicedetails->total,
                    'details' => $rowinvoicedetails,
                ];

                continue;
            }

            $rowitem = DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first();

            if (($rowitem->barcodeable ?? null) == 1) {
                $rowbarcode = DB::table('tbl_item_barcode')->where('id', $rowinvoicedetails->item_details_id ?? null)->first();
                $gweight = $missingRowGuards && ! $rowbarcode
                    ? (float) $rowinvoicedetails->gweight
                    : (float) ($rowbarcode->gweighttag ?? 0);
            } else {
                $gweight = (float) $rowinvoicedetails->gweight;
            }

            $totalgweight += $gweight;

            $rows[] = [
                'noweight' => false,
                'quantity' => $rowinvoicedetails->quantity,
                'description' => $rowinvoicedetails->description,
                'karat' => $rowitem->karat ?? ($missingRowGuards ? null : ''),
                'gweight' => $gweight,
                'total' => $rowinvoicedetails->total,
                // Settings > Invoice Templates only: the raw line, for the optional purity /
                // making columns. The built-in sheets never read it.
                'details' => $rowinvoicedetails,
            ];
        }

        return ['rows' => $rows, 'totalgweight' => $totalgweight];
    }

    /** invoice1.php: raw detail rows plus the payment totals per method. */
    protected function layout1Data(object $rowinvoice, $invoicedetails): array
    {
        $rows = [];
        foreach ($invoicedetails as $rowinvoicedetails) {
            $rows[] = [
                'details' => $rowinvoicedetails,
                'item' => DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first(),
            ];
        }

        $sumByMethod = fn (int $methodId) => (float) DB::table('tbl_transaction_currency')
            ->where('method', $methodId)
            ->where('invoiceidpaid', $rowinvoice->id)
            ->sum('amount');

        return [
            'rows' => $rows,
            'paidcash' => $sumByMethod(1),
            'paidcard' => $sumByMethod(2),
            'paidzelle' => $sumByMethod(3),
            'paidcheque' => $sumByMethod(4),
            'paidbank' => $sumByMethod(5),
        ];
    }
}
