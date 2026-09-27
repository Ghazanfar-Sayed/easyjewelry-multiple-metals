<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveenterlayaway) in modals/modalenterlayaway.php */
class ModalenterlayawayController extends Controller
{
    public function store(Request $request)
    {
        $itemdetailsid = (int) $request->input('itemdetailsidenterlayaway');

        try {
            DB::transaction(function () use ($request, $itemdetailsid) {
                $rowitem = DB::table('tbl_item_barcode')->select('branch')->where('id', $itemdetailsid)->first();

                DB::table('tbl_layaway')->insert([
                    'date' => todbdate($request->input('enterlayawaydate'), '1970-01-01'),
                    'party' => (int) $request->input('enterlayawayparty'),
                    'item_details_id' => $itemdetailsid,
                    'price' => (float) $request->input('priceenterlayaway', 0),
                    'branch' => $rowitem?->branch,
                    'creator' => Legacy::userId(),
                ]);

                DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update(['layaway' => 1]);
            });
        } catch (QueryException $e) {
            // legacy: a failed execute() silently re-rendered the page
            return swal_redirect('Please try again !', $e->getMessage());
        }

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
