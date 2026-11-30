<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewinvoice1.php — read-only "View Invoice" form (variant 1). */
class Viewinvoice1Controller extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $id = (int) $request->query('id');

        $roweditinvoice = DB::table('tbl_invoice')->where('id', $id)->first();

        if (! $roweditinvoice) {
            return redirect('/');
        }

        $branch = $roweditinvoice->branch;

        validatepermission($sessionbranch, $branch);

        // Detail rows + the tbl_item lookup the legacy JS loop did per row
        $editinvoicedetails = [];
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitembarcodeable = DB::table('tbl_item')->where('id', $roweditinvoicedetails->item_id)->first();
            $editinvoicedetails[] = ['details' => $roweditinvoicedetails, 'item' => $rowitembarcodeable];
        }

        $availableitems = $this->getavailableitemseditinvoice($id);

        return view('pages.viewinvoice1', [
            'id' => $id,
            'pagebranch' => $branch,
            'roweditinvoice' => $roweditinvoice,
            'editinvoicedetails' => $editinvoicedetails,
            'availableitems' => $availableitems,
        ] + EditinvoiceController::invoiceMetalVars($roweditinvoice));
    }

    /** Port of the page-local getavailableitemseditinvoice($pdo, $id) (no branch filter in this variant). */
    private function getavailableitemseditinvoice(int $id): string
    {
        $output = '';

        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $roweditinvoicedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditinvoicedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        foreach (DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)->get() as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
