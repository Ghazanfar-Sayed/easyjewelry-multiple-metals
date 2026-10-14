<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of initiatenewinventorylocationsystem.php — one-off maintenance script that logs
 * the current location of every available barcode in tbl_location_change (one batch, from
 * "Unspecified"). Like the legacy script it only renders the page shell afterwards.
 *
 * Deviation: the legacy script always wrote batch 1 (merging into any existing batch 1)
 * and stored the barcode text. The rows now go into the next free batch and carry the
 * barcode row id, like every other tbl_location_change writer, so the Location Change
 * History and the location change audit read them correctly.
 */
class InitiatenewinventorylocationsystemController extends PageController
{
    public function index(Request $request)
    {
        $userid = Legacy::userId();

        $subdetails = DB::table('tbl_item_barcode')
            ->select('id', 'location')
            ->where('available', 0)
            ->where('location', '!=', 0)
            ->get();

        DB::transaction(function () use ($subdetails, $userid) {
            $batch = 1;

            $rowbatch = DB::table('tbl_location_change')->orderByDesc('batch')->limit(1)->first();
            if ($rowbatch) {
                $batch = (int) $rowbatch->batch + 1;
            }

            foreach ($subdetails as $rowsubdetails) {
                DB::table('tbl_location_change')->insert([
                    'batch' => $batch,
                    'date' => date('Y-m-d'),
                    'barcode' => $rowsubdetails->id,
                    'from_location' => 0,
                    'to_location' => $rowsubdetails->location,
                    'creator' => $userid,
                ]);
            }

            recordLocationChangeAudit($batch, 'Added', $userid);
        });

        return view('pages.initiatenewinventorylocationsystem');
    }
}
