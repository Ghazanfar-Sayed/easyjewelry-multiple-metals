<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of invoice1.php — stand-alone A4 invoice print view (variant 1). */
class Invoice1Controller extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');
        $type = $request->query('type');

        if ($id === null || $id === '') {
            return redirect('/');
        }

        $sessionbranch = Legacy::sessionBranch();

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_sales_return')->where('id', (int) $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_invoice')->where('id', (int) $id)->first();
        }

        if (! $rowinvoice) {
            return redirect('/');
        }

        $branch = $rowinvoice->branch;

        validatepermission($sessionbranch, $branch);

        $allowedurls = null;

        if (Legacy::role() != 1) {

            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();

            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            if (! in_array('invoice.php', $allowedurls) || (Legacy::userId() != ($rowinvoice->creator ?? null) && ! Legacy::seesAllUsers())) {
                return redirect('/');
            }
        }

        if (Legacy::role() == 1 || (isset($allowedurls) && in_array('invoice.php', $allowedurls) && (Legacy::userId() == ($rowinvoice->creator ?? null) || Legacy::seesAllUsers()))) {
            if ($type === null || $type != 2) {
                recordInvoiceAudit($rowinvoice->id, 'Printed', Legacy::userId());
            } else {
                recordSalesReturnAudit($rowinvoice->id, 'Printed', Legacy::userId());
            }
        }
        // FTA plan R1.6: a voided document prints VOID, in the everyday and the FTA print alike (layouts/print)
        view()->share('voidStamp', VoidedDocument::info($type == 2 ? 'salesreturn' : 'invoice', $rowinvoice->id));

        $method = 'Cash';

        if (($rowinvoice->invoiceterm ?? null) == 2) {
            $method = 'Credit/Debit Card';
        } elseif (($rowinvoice->invoiceterm ?? null) == 3) {
            $method = 'Zelle';
        } elseif (($rowinvoice->invoiceterm ?? null) == 4) {
            $method = 'Cheque';
        } elseif (($rowinvoice->invoiceterm ?? null) == 5) {
            $method = 'Bank Wire';
        }

        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();

        $rowbranch = DB::table('tbl_branch')->where('id', $rowinvoice->branch)->first();

        if ($type == 2) {
            $invoicedetails = DB::table('tbl_sales_return_details')->where('salesreturn_id', (int) $id)->get();
        } else {
            $invoicedetails = DB::table('tbl_invoice_details')->where('invoice_id', (int) $id)->get();
        }

        if ($type == 2) {
            $typeuf = 'Sales Return Voucher Unfix';
            $shortcut = 'MSR';
            if (($rowinvoice->invoicetype ?? null) == 2) {
                $typeuf = 'Sales Return Voucher Fix';
                $shortcut = 'MSR';
            }
        } else {
            $typeuf = 'Sales Voucher Unfix';
            $shortcut = 'MSU';
            if (($rowinvoice->invoicetype ?? null) == 2) {
                $typeuf = 'Sales Voucher Fix';
                $shortcut = 'MSF';
            }
        }

        // Item rows (legacy: while loop with a tbl_item lookup per detail row)
        $rows = [];
        foreach ($invoicedetails as $rowinvoicedetails) {
            $rowitem = DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first();
            $rows[] = ['details' => $rowinvoicedetails, 'item' => $rowitem];
        }

        // Payment totals by method
        $sumByMethod = function (int $methodId) use ($rowinvoice) {
            return (float) DB::table('tbl_transaction_currency')
                ->where('method', $methodId)
                ->where('invoiceidpaid', $rowinvoice->id)
                ->sum('amount');
        };
        $rowcash = (object) ['amount' => $sumByMethod(1)];
        $rowcard = (object) ['amount' => $sumByMethod(2)];
        $rowzelle = (object) ['amount' => $sumByMethod(3)];
        $rowcheque = (object) ['amount' => $sumByMethod(4)];
        $rowbank = (object) ['amount' => $sumByMethod(5)];

        return view('pages.invoice1', [
            'id' => $id,
            'type' => $type,
            'rowinvoice' => $rowinvoice,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'rows' => $rows,
            'method' => $method,
            'typeuf' => $typeuf,
            'shortcut' => $shortcut,
            'rowcash' => $rowcash,
            'rowcard' => $rowcard,
            'rowzelle' => $rowzelle,
            'rowcheque' => $rowcheque,
            'rowbank' => $rowbank,
        ]);
    }
}
