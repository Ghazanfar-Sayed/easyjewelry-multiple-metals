<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveadditem) in modals/modaladditem.php */
class ModaladditemController extends Controller
{
    public function store(Request $request)
    {
        try {
            $id = DB::table('tbl_item')->insertGetId([
                'karat' => (string) $request->input('karatadditem'),
                'item_code' => (string) $request->input('itemcodeadditem'),
                'standard_purity' => (float) $request->input('standard_purityadditem'),
                'actual_purity' => (float) $request->input('actual_purityadditem'),
                'description' => (string) $request->input('descriptionadditem'),
                'taxable' => (int) $request->input('taxableadditem'),
                'barcodeable' => (int) $request->input('barcodeableadditem'),
                'category_id' => (int) $request->input('categoryadditem') ?: null,
            ]);
            recordItemAudit($id, 'Added', $request->user()->userid ?? 0);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Item ');
        }

        return back();
    }
}
