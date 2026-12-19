<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of multipletransfermetal.php — a stand-alone one-off script (no header.php)
 * that transfers a hard-coded list of barcodes from branch 2 to branch 1.
 *
 * The legacy file only checked the session (now the auth middleware) and printed
 * nothing besides includes/cdns.php, so the view is an empty print layout.
 * NOTE: every GET request re-runs the transfers, exactly like the legacy script.
 */
class MultipletransfermetalController extends PageController
{
    public function index(Request $request)
    {
        $ids = '102277,102279,102280,102282,102284,102285,102288,102290,102291,102292,102293,102294,102297,102299,102322,102323,102324,102325,102326,102327,102329,102330,102331,102332,102336,102337,102597,102598,102599,102600,102601,102602,102603,102604,102605,102606,102607,102608,102609,102610,102611,102612,102613,102614,102615,102616,102617,102618,102619,102620,102621,102622,102623,102624,102625,102626,102627,102628,102905,102906,102907,103034,103035,103036,103037,103040,103042,103045,103046,103047,103048,103050,103051,103052,103053,103054,103055,103056,103058,103059,103060,103146,103147,103148,103149,103150,103151,103152,103153,103154,103157,103158,103159,103160,103161,103167,103168,103186,103187,103188,103189,103190,103191,103192,103194,103195,103196,103197,103476,103477,103478,103479,103482,103483,103484,103486,103544,103545,103546,103547,103548,103549,103550,103551,103552,103553,103745,103747,103749,103750,103751,103752,103753,103754,103755,103768,103769,104037,104038,104039,104040,104123,104124,104381,104536,104537,104538';
        $array = explode(',', $ids);

        foreach ($array as $item) {
            $one = 1;
            $two = 2;

            $rowitembarcode = DB::table('tbl_item_barcode')->where('id', (int) $item)->first();

            // Legacy inserted whatever the (possibly missing) row held; a missing row
            // would have failed the insert (and then fatal-errored on "$print_r").
            $transfer_id = DB::table('tbl_transfer_metal')->insertGetId([
                'type' => $one,
                'date' => date('Y-m-d'),
                'item_id' => (int) ($rowitembarcode->item_id ?? 0),
                'item_details_id' => (string) ($rowitembarcode->barcode ?? ''),
                'from_branch' => $two,
                'to_branch' => $one,
                'quantity' => $one,
                'gweight' => (float) ($rowitembarcode->gweight ?? 0),
                'purity' => (float) ($rowitembarcode->purity ?? 0),
                'pweight' => (float) ($rowitembarcode->pweight ?? 0),
                'creator' => $one,
            ]);

            if ($one == 1) {
                $out_type = 5;

                DB::table('tbl_item_barcode')->where('id', (int) ($rowitembarcode->id ?? 0))->update([
                    'out_type' => $out_type,
                    'out_ref_id' => $transfer_id,
                    'out_ref_details_id' => $transfer_id,
                ]);

                DB::table('tbl_item_barcode')->where('id', (int) ($rowitembarcode->id ?? 0))->update([
                    'available' => 1,
                ]);

                $in_type = 5;

                DB::table('tbl_item_barcode')->insert([
                    'in_type' => $in_type,
                    'in_ref_id' => $transfer_id,
                    'in_ref_details_id' => $transfer_id,
                    'item_id' => (int) ($rowitembarcode->item_id ?? 0),
                    'description' => (string) ($rowitembarcode->description ?? ''),
                    'purity' => (float) ($rowitembarcode->purity ?? 0),
                    'gweight' => (float) ($rowitembarcode->gweight ?? 0),
                    'gweighttag' => (float) ($rowitembarcode->gweighttag ?? 0),
                    'remarks' => (string) ($rowitembarcode->remarks ?? ''),
                    'location' => (int) ($rowitembarcode->location ?? 0),
                    'pweight' => (float) ($rowitembarcode->pweight ?? 0),
                    'unitmaking' => (float) ($rowitembarcode->unitmaking ?? 0),
                    // the piece's stones travel with it (App\Support\Stones)
                    'stone_weight' => (float) ($rowitembarcode->stone_weight ?? 0),
                    'stone_value' => (float) ($rowitembarcode->stone_value ?? 0),
                    'branch' => $one,
                    'barcode' => (string) ($rowitembarcode->barcode ?? ''),
                ]);
            }

            recordTransferMetalAudit($transfer_id, 'Added', Legacy::userId());
        }

        return view('pages.multipletransfermetal');
    }
}
