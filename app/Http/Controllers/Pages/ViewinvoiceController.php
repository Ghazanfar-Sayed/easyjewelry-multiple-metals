<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewinvoice.php — read-only view of one invoice (same form as editinvoice). */
class ViewinvoiceController extends PageController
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

        $availableitems = $this->getavailableitemseditinvoice($id, $branch);

        return view('pages.viewinvoice', compact('id', 'roweditinvoice', 'branch', 'details', 'payments', 'availableitems', 'sessionbranch') + EditinvoiceController::invoiceMetalVars($roweditinvoice));
    }

    /** Legacy getavailableitemseditinvoice($pdo,$id,$branch) defined inside viewinvoice.php. */
    private function getavailableitemseditinvoice($id, $branch): string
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
            ->get();

        foreach ($selectavailablebarcodes as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
