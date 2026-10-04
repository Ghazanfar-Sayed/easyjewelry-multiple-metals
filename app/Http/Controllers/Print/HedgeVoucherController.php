<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/invoice/{id}/hedge-voucher — hedgevoucher.php ("Purchase Hedge Voucher").
 * ?type=2 prints the voucher of a sales return. Copy of Pages\HedgevoucherController.
 */
class HedgeVoucherController extends PrintController
{
    public function show(Request $request, int $id)
    {
        $type = $request->query('type');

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

        $this->guard($type == 2 ? 'sales_return.print' : 'invoice.print', $rowinvoice);

        $duedatecalc = $this->dueDate($rowinvoice->date, $rowinvoice->invoiceterm ?? null);
        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $invoicedetails = $type == 2
            ? DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get()
            : DB::table('tbl_invoice_details')->where('invoice_id', $id)->get();

        $rows = [];
        foreach ($invoicedetails as $rowinvoicedetails) {
            $rows[] = [
                'detail' => $rowinvoicedetails,
                'item' => DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first(),
            ];
        }

        return view('print.hedge-voucher', [
            'id' => $id,
            'type' => $type,
            'rowinvoice' => $rowinvoice,
            'branch' => $branch,
            'duedatecalc' => $duedatecalc,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'rows' => $rows,
            'fmt' => PrintLocale::spellout(),
            'typeuf' => 'Purchase Hedge Voucher',
            'shortcut' => 'PHV',
            'backUrl' => $type == 2
                ? route('filament.admin.resources.sales-returns.index')
                : route('filament.admin.resources.invoices.index'),
        ]);
    }
}
