<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\GoldLedger\ItemMetal;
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

        // PORT-ERA ADDITION: gold ledger metal — keep on re-port. Blank (the page did not fill
        // the select) keeps the stored metal; once the ledger is live an item with ledger history
        // keeps it too (Item::metalLocked()).
        $metal = $request->filled('metaledititem') ? (int) $request->input('metaledititem') : null;
        if ($metal !== null && ! array_key_exists($metal, ItemMetal::OPTIONS)) {
            $metal = null;
        }
        if ($metal !== null && $metal !== (int) DB::table('tbl_item')->where('id', $id)->value('metal') && Item::metalLocked($id)) {
            return swal_redirect('Please try again !', Item::METAL_LOCKED_MESSAGE);
        }

        try {
            DB::table('tbl_item')->where('id', $id)->update([
                'karat' => (string) $request->input('karatedititem'),
                'item_code' => (string) $request->input('itemcodeedititem'),
                'standard_purity' => (float) $request->input('standard_purityedititem'),
                'actual_purity' => (float) $request->input('actual_purityedititem'),
                'description' => (string) $request->input('descriptionedititem'),
                'taxable' => (int) $request->input('taxableedititem'),
                'barcodeable' => (int) $request->input('barcodeableedititem'),
                'category_id' => (int) $request->input('categoryedititem') ?: null,
            ] + ($metal !== null ? ['metal' => $metal] : [])); // PORT-ERA ADDITION: gold ledger metal — keep on re-port
            recordItemAudit($id, 'Edited', $request->user()->userid ?? 0, $before);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Item ');
        }

        return back();
    }
}
