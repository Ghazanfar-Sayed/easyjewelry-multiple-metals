<?php

namespace App\Http\Controllers\Pages;

use App\Services\BarcodeHistoryService;
use Illuminate\Http\Request;

/**
 * Added after the port — "Barcode History" (/barcodehistory?barcode=000123, or ?id=<tbl_item_barcode id>):
 * every transaction of one barcoded piece, opened from the History button on the Metal Barcodes
 * rows; the search box takes a typed or scanned barcode. See App\Services\BarcodeHistoryService.
 *
 * No legacy file to grant it: roles that may open viewbarcodes.php may open it
 * (EnsureAllowedUrl::ALIASES).
 */
class BarcodehistoryController extends PageController
{
    public function index(Request $request)
    {
        $barcode = trim((string) $request->query('barcode', ''));
        if ($barcode === '' && (int) $request->query('id', 0) > 0) {
            $barcode = (string) BarcodeHistoryService::barcodeOf($request->query('id'));
        }

        $history = $barcode === '' ? null : app(BarcodeHistoryService::class)->history($barcode);

        return view('pages.barcodehistory', compact('barcode', 'history'));
    }
}
