<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of initiatenewinventorylocationsystem.php — one-off maintenance script that seeds
 * tbl_location_change (batch 1, from "Unspecified") with the current location of every
 * available barcode. Like the legacy script it only renders the page shell afterwards.
 */
class InitiatenewinventorylocationsystemController extends PageController
{
    public function index(Request $request)
    {
        $userid = Legacy::userId();

        $subdetails = DB::table('tbl_item_barcode')
            ->select('barcode', 'location')
            ->where('available', 0)
            ->where('location', '!=', 0)
            ->get();

        DB::transaction(function () use ($subdetails, $userid) {
            foreach ($subdetails as $rowsubdetails) {
                $zero = 0;
                $one = 1;

                DB::table('tbl_location_change')->insert([
                    'batch' => $one,
                    'date' => date('Y-m-d'),
                    'barcode' => $rowsubdetails->barcode,
                    'from_location' => $zero,
                    'to_location' => $rowsubdetails->location,
                    'creator' => $userid,
                ]);
            }
        });

        return view('pages.initiatenewinventorylocationsystem');
    }
}
