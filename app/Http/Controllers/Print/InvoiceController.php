<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/invoice/{id} — the Filament URL of the legacy invoice print files.
 *
 *   ?layout=1  -> invoice1.php (A5 variant with the payment breakdown)
 *   ?layout=2  -> invoice2.php (variant with the return conditions + memo)
 *   (default)  -> invoice.php  (tax invoice + KYC page)
 *   ?type=2    -> the same page for a sales return (tbl_sales_return)
 *   ?to=1      -> the legacy "T" flag (set by invoice.php, never printed)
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

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_sales_return')->where('id', $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_invoice')->where('id', $id)->first();
        }

        if (! $rowinvoice) {
            abort(404);
        }

        $branch = $rowinvoice->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        // invoice.php / invoice1.php / invoice2.php all guard on "invoice.php".
        $allowedurls = $this->guard('invoice.php', $rowinvoice);

        if ($allowedurls === null
            || (in_array('invoice.php', $allowedurls) && Legacy::userId() == ($rowinvoice->salesman ?? null))) {
            if (! isset($type) || $type != 2) {
                recordInvoiceAudit($rowinvoice->id, 'Printed', Legacy::userId());
            }
        }

        $method = $this->invoiceMethod($rowinvoice);
        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        if ($type == 2) {
            $invoicedetails = DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get();
            $typeuf = ($rowinvoice->invoicetype ?? null) == 2 ? 'Sales Return Voucher Fix' : 'Sales Return Voucher Unfix';
            $shortcut = 'MSR';
        } else {
            $invoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', $id)->get();
            $typeuf = ($rowinvoice->invoicetype ?? null) == 2 ? 'Sales Voucher Fix' : 'Sales Voucher Unfix';
            $shortcut = ($rowinvoice->invoicetype ?? null) == 2 ? 'MSF' : 'MSU';
        }

        $backUrl = $type == 2
            ? route('filament.admin.resources.sales-returns.index')
            : route('filament.admin.resources.invoices.index');

        $shared = compact('id', 'type', 'to', 'rowinvoice', 'branch', 'method', 'rowparty', 'rowbranch',
            'typeuf', 'shortcut', 'backUrl');

        if ($layout === '1') {
            return view('print.invoice1', $shared + $this->layout1Data($rowinvoice, $invoicedetails));
        }

        if ($layout === '2') {
            return view('print.invoice2', $shared + $this->weightedRows($invoicedetails));
        }

        return view('print.invoice', $shared + $this->defaultData($rowinvoice, $invoicedetails, $branch));
    }

    /** invoice.php: item rows, the (never used) filler rows and $totalgweight. */
    protected function defaultData(object $rowinvoice, $invoicedetails, int|string|null $branch): array
    {
        $data = $this->weightedRows($invoicedetails);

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
            'stamppath' => $this->stampPath($branch),
        ];
    }

    /**
     * The shared invoice.php / invoice2.php loop: rows with gweight 0 print "-" for
     * karat and weight, barcode items take their weight from tbl_item_barcode.gweighttag.
     */
    protected function weightedRows($invoicedetails): array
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
                ];

                continue;
            }

            $rowitem = DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first();

            if (($rowitem->barcodeable ?? null) == 1) {
                $rowbarcode = DB::table('tbl_item_barcode')->where('id', $rowinvoicedetails->item_details_id ?? null)->first();
                $gweight = (float) ($rowbarcode->gweighttag ?? 0);
            } else {
                $gweight = (float) $rowinvoicedetails->gweight;
            }

            $totalgweight += $gweight;

            $rows[] = [
                'noweight' => false,
                'quantity' => $rowinvoicedetails->quantity,
                'description' => $rowinvoicedetails->description,
                'karat' => $rowitem->karat ?? '',
                'gweight' => $gweight,
                'total' => $rowinvoicedetails->total,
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
