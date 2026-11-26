<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of stockaging.php — age (days since inward document) of every available barcode.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs, no
 * "All metals"), the barcodes of the items of that metal only.
 */
class StockagingController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $metalTabs = MetalTabs::make($sessionbranch, $request->query('metal'));

        $items = Metal::whereItemMetal(branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch), $metalTabs->metal())
            ->where('layaway', 0)
            ->where('available', 0)
            ->get();

        $rows = [];

        // Legacy left $tablename from the previous iteration when in_type matched none of the cases.
        $tablename = null;
        $tablenames = [];
        $refids = [];

        foreach ($items as $i => $rowitem) {
            if ($rowitem->in_type == 1) {
                $tablename = 'tbl_bill';
            } elseif ($rowitem->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
            } elseif ($rowitem->in_type == 4) {
                $tablename = 'tbl_opening';
            } elseif ($rowitem->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
            }

            $tablenames[$i] = $tablename;
            if ($tablename !== null) {
                $refids[$tablename][(int) $rowitem->in_ref_id] = true;
            }
        }

        // the inward documents' dates in one query per table (was one query per barcode)
        $refdates = [];
        foreach ($refids as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 1000) as $chunk) {
                try {
                    $refdates[$table] = ($refdates[$table] ?? []) + DB::table($table)->whereIn('id', $chunk)->pluck('date', 'id')->all();
                } catch (QueryException) {
                    // legacy: a failing lookup counted as a missing source row
                }
            }
        }
        $itemcodes = DB::table('tbl_item')->pluck('item_code', 'id')->all();

        foreach ($items as $i => $rowitem) {
            $tablename = $tablenames[$i];
            $refdate = $tablename !== null ? ($refdates[$tablename][(int) $rowitem->in_ref_id] ?? null) : null;

            // new DateTime(null) in the legacy code meant "now" when the source row was missing.
            $earlier = new DateTime($refdate ?? 'now');
            $later = new DateTime;

            $abs_diff = $later->diff($earlier)->format('%a');

            $rows[] = [
                'item' => $rowitem,
                'item_code' => $itemcodes[$rowitem->item_id] ?? '',
                'abs_diff' => $abs_diff,
            ];
        }

        return view('pages.stockaging', compact('weight_accuracy', 'rows', 'metalTabs'));
    }
}
