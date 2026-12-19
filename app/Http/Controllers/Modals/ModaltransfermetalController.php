<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savetransfermetal) in modals/modaltransfermetal.php */
class ModaltransfermetalController extends Controller
{
    /** PORT-ERA ADDITION: flash key naming the pop-up (its element id) that Save & New opens again on the page it returns to. */
    public const REOPEN = 'save_and_new_modal';

    public function store(Request $request)
    {
        if (! $request->has('savetransfermetal')) {
            return back();
        }

        // App\Support\Metal: the receiving branch must trade the item's metal
        $tobranch = $request->input('tobranchtransfermetal');
        if (($untraded = Metal::untradedItems($tobranch, [$request->input('itemidtransfermetal')])) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($tobranch, $untraded));
        }

        $transfer_id = DB::transaction(function () use ($request) {
            $type = (int) $request->input('typetransfermetal');
            $itemid = (int) $request->input('itemidtransfermetal');
            $itemdetailsid = (int) $request->input('itemdetailsidtransfermetal');
            $frombranch = (int) $request->input('frombranchtransfermetal');
            $tobranch = (int) $request->input('tobranchtransfermetal');
            $quantity = (float) $request->input('quantitytransfermetal', 0);
            $gweight = (float) $request->input('gweighttransfermetal', 0);
            $purity = (float) $request->input('puritytransfermetal', 0);
            $pweight = (float) $request->input('pweighttransfermetal', 0);

            $transfer_id = DB::table('tbl_transfer_metal')->insertGetId([
                'type' => $type,
                'date' => todbdate($request->input('transfermetaldate'), '1970-01-01'),
                'item_id' => $itemid,
                'item_details_id' => $itemdetailsid,
                'from_branch' => $frombranch,
                'to_branch' => $tobranch,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'purity' => $purity,
                'pweight' => $pweight,
                'creator' => Legacy::userId(),
            ]);

            if ($type == 1) {
                $out_type = 5;
                DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update([
                    'out_type' => $out_type,
                    'out_ref_id' => $transfer_id,
                    'out_ref_details_id' => $transfer_id,
                ]);

                DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update(['available' => 1]);

                $rowitembarcode = DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->first();

                $in_type = 5;
                DB::table('tbl_item_barcode')->insert([
                    'in_type' => $in_type,
                    'in_ref_id' => $transfer_id,
                    'in_ref_details_id' => $transfer_id,
                    'item_id' => $rowitembarcode->item_id ?? null,
                    'description' => $rowitembarcode->description ?? null,
                    'purity' => $rowitembarcode->purity ?? null,
                    'gweight' => $rowitembarcode->gweight ?? null,
                    'gweighttag' => $rowitembarcode->gweighttag ?? null,
                    'remarks' => $rowitembarcode->remarks ?? null,
                    'location' => $rowitembarcode->location ?? null,
                    'pweight' => $rowitembarcode->pweight ?? null,
                    'unitmaking' => $rowitembarcode->unitmaking ?? null,
                    // the piece's stones travel with it (App\Support\Stones)
                    'stone_weight' => $rowitembarcode->stone_weight ?? 0,
                    'stone_value' => $rowitembarcode->stone_value ?? 0,
                    'branch' => $tobranch,
                    'barcode' => $rowitembarcode->barcode ?? null,
                ]);
            } elseif ($type == 2) {
                $check1 = DB::table('tbl_item_nonbarcode')->where('item_id', $itemid)->where('branch', $tobranch)->count();
                $check2 = DB::table('tbl_item_nonbarcode')->where('item_id', $itemid)->where('branch', $frombranch)->count();

                // tbl_transfer_metal carries no making columns, so the value travels with the
                // weight: the rate prevailing in the SOURCE branch is what arrives in the
                // destination. Read before anything moves (see TransferMetal::save()).
                $rate = fetchnonbarcodemakingrate($itemid, $frombranch);

                if ($check1 == 1 && $check2 == 1) {
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                        [$quantity, $gweight, $pweight, $itemid, $frombranch]
                    );

                    // stock leaves the source at the prevailing rate, so the source rate is left
                    // alone; the destination blends the arriving rate in
                    nonbarcode_blend_rate($itemid, $tobranch, (float) $gweight, $rate);

                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [$quantity, $gweight, $pweight, $itemid, $tobranch]
                    );
                } else {
                    if ($check1 == 1) {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $itemid,
                            'rem_qty' => -1 * $quantity,
                            'rem_gweight' => -1 * $gweight,
                            'rem_pweight' => -1 * $pweight,
                            'unitmaking' => $rate,
                            'branch' => $frombranch,
                        ]);
                    } elseif ($check2 == 1) {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $itemid,
                            'rem_qty' => $quantity,
                            'rem_gweight' => $gweight,
                            'rem_pweight' => $pweight,
                            'unitmaking' => $rate,
                            'branch' => $tobranch,
                        ]);
                    }
                }
            }

            recordTransferMetalAudit($transfer_id, 'Added', Legacy::userId());

            return $transfer_id;
        });

        // PORT-ERA ADDITION: Save & New — back to the page the pop-up was opened from, with the notice and
        // the pop-up opened again, empty (modals/modaltransfermetal reads REOPEN). There is no printable
        // transfer, so the notice links to the transfer list.
        $saveAndNew = SaveAndNew::redirect($request, url()->previous(), 'Metal transfer #'.$transfer_id.' saved', '/viewtransfersmt', 'View list');
        if ($saveAndNew) {
            return $saveAndNew->with(self::REOPEN, 'transfermetlamodal');
        }

        return back();
    }
}
