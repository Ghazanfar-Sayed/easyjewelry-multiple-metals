<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savechangelocation) in modals/modalchangelocation.php */
class ModalchangelocationController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('savechangelocation')) {
            return back();
        }

        $items = (array) $request->input('itemschangelocation', []);
        $newlocation = (int) $request->input('locationchangelocation', 0);

        DB::transaction(function () use ($items, $newlocation) {
            $batch = 1;

            $rowbatch = DB::table('tbl_location_change')->orderByDesc('batch')->limit(1)->first();
            if ($rowbatch) {
                $batch = (int) $rowbatch->batch + 1;
            }

            for ($i = 0; $i < count($items); $i++) {
                $barcodeid = (int) $items[$i];

                $rowoldlocation = DB::table('tbl_item_barcode')->where('id', $barcodeid)->first();
                if (! $rowoldlocation) {
                    continue;
                }

                if ($rowoldlocation->location != $newlocation) {
                    $oldlocation = $rowoldlocation->location;

                    $updated = DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['location' => $newlocation]);

                    if ($updated !== false) {
                        DB::table('tbl_location_change')->insert([
                            'batch' => $batch,
                            'date' => date('Y-m-d'),
                            'barcode' => $barcodeid,
                            'from_location' => $oldlocation,
                            'to_location' => $newlocation,
                            'creator' => Legacy::userId(),
                        ]);
                    }
                }
            }

            recordLocationChangeAudit($batch, 'Added', Legacy::userId());
        });

        return back();
    }
}
