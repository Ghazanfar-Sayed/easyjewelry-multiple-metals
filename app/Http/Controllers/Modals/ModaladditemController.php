<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Metal;
use App\Models\VatCode;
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
                'karat' => mb_substr(trim((string) $request->input('karatadditem')), 0, 20),
                'item_code' => (string) $request->input('itemcodeadditem'),
                'standard_purity' => (float) $request->input('standard_purityadditem'),
                'actual_purity' => (float) $request->input('actual_purityadditem'),
                'description' => (string) $request->input('descriptionadditem'),
                // a VAT code decides the taxable flag (App\Models\VatCode)
                'taxable' => VatCode::taxableFor($request->input('vatcodeadditem')) ?? (int) $request->input('taxableadditem'),
                'barcodeable' => (int) $request->input('barcodeableadditem'),
                'category_id' => (int) $request->input('categoryadditem') ?: null,
                'metal_type_id' => Metal::normalise($request->input('metaltypeadditem')),
                'vat_code_id' => VatCode::taxableFor($request->input('vatcodeadditem')) === null ? null : (int) $request->input('vatcodeadditem'),
            ]);
            Metal::flush();
            recordItemAudit($id, 'Added', $request->user()->userid ?? 0);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Item ');
        }

        return back();
    }
}
