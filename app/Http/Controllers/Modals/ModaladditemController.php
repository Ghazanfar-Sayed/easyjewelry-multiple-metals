<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\GoldLedger\ItemMetal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveadditem) in modals/modaladditem.php */
class ModaladditemController extends Controller
{
    public function store(Request $request)
    {
        // PORT-ERA ADDITION: gold ledger metal — keep on re-port. "Auto" (blank) or an unknown
        // value takes the default ItemMetal::derive() reads from the karat / description.
        $metal = (int) $request->input('metaladditem');
        if (! $request->filled('metaladditem') || ! array_key_exists($metal, ItemMetal::OPTIONS)) {
            $metal = ItemMetal::derive((string) $request->input('karatadditem'), (string) $request->input('descriptionadditem'), (float) $request->input('standard_purityadditem'));
        }

        try {
            $id = DB::table('tbl_item')->insertGetId([
                'karat' => (string) $request->input('karatadditem'),
                'metal' => $metal, // PORT-ERA ADDITION: gold ledger metal — keep on re-port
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
