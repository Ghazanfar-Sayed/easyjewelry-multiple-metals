<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\VatCode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveedititem) in modals/modaledititem.php */
class ModaledititemController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('edititemid');
        $before = captureItemState($id);

        try {
            DB::table('tbl_item')->where('id', $id)->update([
                'karat' => (string) $request->input('karatedititem'),
                'item_code' => (string) $request->input('itemcodeedititem'),
                'standard_purity' => (float) $request->input('standard_purityedititem'),
                'actual_purity' => (float) $request->input('actual_purityedititem'),
                'description' => (string) $request->input('descriptionedititem'),
                // a VAT code decides the taxable flag (App\Models\VatCode)
                'taxable' => VatCode::taxableFor($request->input('vatcodeedititem')) ?? (int) $request->input('taxableedititem'),
                'barcodeable' => (int) $request->input('barcodeableedititem'),
                'category_id' => (int) $request->input('categoryedititem') ?: null,
                'vat_code_id' => VatCode::taxableFor($request->input('vatcodeedititem')) === null ? null : (int) $request->input('vatcodeedititem'),
            ]);
            recordItemAudit($id, 'Edited', $request->user()->userid ?? 0, $before);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Item ');
        }

        return back();
    }
}
