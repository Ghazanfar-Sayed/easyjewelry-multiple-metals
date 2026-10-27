<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savetransfermetalmultiple) in modals/modaltransfermetalmultiple.php */
class ModaltransfermetalmultipleController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('savetransfermetalmultiple')) {
            return back();
        }

        $ids = (array) $request->input('itemdetailsidtransfermetalmultiple', []);
        $tobranch = (int) $request->input('tobranchtransfermetalmultiple');
        $date = todbdate($request->input('transfermetalmultipledate'), '1970-01-01');

        // App\Support\Metal: the receiving branch must trade the metal of every item
        $itemIds = DB::table('tbl_item_barcode')->whereIn('id', array_map('intval', $ids))->pluck('item_id')->all();
        if (($untraded = Metal::untradedItems($tobranch, $itemIds)) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($tobranch, $untraded));
        }

        DB::transaction(function () use ($ids, $tobranch, $date) {
            for ($i = 0; $i < count($ids); $i++) {
                $detailsid = (int) $ids[$i];

                $rowitembarcode = DB::table('tbl_item_barcode')->where('id', $detailsid)->first();

                if ($rowitembarcode && (int) $rowitembarcode->available == 0) {
                    $one = 1;

                    $transfer_id = DB::table('tbl_transfer_metal')->insertGetId([
                        'type' => $one,
                        'date' => $date,
                        'item_id' => $rowitembarcode->item_id,
                        'item_details_id' => $detailsid,
                        'from_branch' => $rowitembarcode->branch,
                        'to_branch' => $tobranch,
                        'quantity' => $one,
                        'gweight' => $rowitembarcode->gweight,
                        'purity' => $rowitembarcode->purity,
                        'pweight' => $rowitembarcode->pweight,
                        'creator' => Legacy::userId(),
                    ]);

                    $out_type = 5;
                    DB::table('tbl_item_barcode')->where('id', $detailsid)->update([
                        'out_type' => $out_type,
                        'out_ref_id' => $transfer_id,
                        'out_ref_details_id' => $transfer_id,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $detailsid)->update(['available' => 1]);

                    $in_type = 5;
                    DB::table('tbl_item_barcode')->insert([
                        'in_type' => $in_type,
                        'in_ref_id' => $transfer_id,
                        'in_ref_details_id' => $transfer_id,
                        'item_id' => $rowitembarcode->item_id,
                        'description' => $rowitembarcode->description,
                        'purity' => $rowitembarcode->purity,
                        'gweight' => $rowitembarcode->gweight,
                        'gweighttag' => $rowitembarcode->gweighttag,
                        'remarks' => $rowitembarcode->remarks,
                        'location' => $rowitembarcode->location,
                        'pweight' => $rowitembarcode->pweight,
                        'unitmaking' => $rowitembarcode->unitmaking,
                        'branch' => $tobranch,
                        'barcode' => $rowitembarcode->barcode,
                    ]);

                    recordTransferMetalAudit($transfer_id, 'Added', Legacy::userId());
                }
            }
        });

        // The legacy file had its redirect commented out and simply re-rendered the page.
        return back();
    }
}
