<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Metal;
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
                'karat' => mb_substr(trim((string) $request->input('karatedititem')), 0, 20),
                'item_code' => (string) $request->input('itemcodeedititem'),
                'standard_purity' => (float) $request->input('standard_purityedititem'),
                'actual_purity' => (float) $request->input('actual_purityedititem'),
                'description' => (string) $request->input('descriptionedititem'),
                'taxable' => (int) $request->input('taxableedititem'),
                'barcodeable' => (int) $request->input('barcodeableedititem'),
                'category_id' => (int) $request->input('categoryedititem') ?: null,
                'metal_type_id' => Metal::normalise($request->input('metaltypeedititem')),
            ]);
            Metal::flush();
            recordItemAudit($id, 'Edited', $request->user()->userid ?? 0, $before);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Item ');
        }

        return back();
    }
}
