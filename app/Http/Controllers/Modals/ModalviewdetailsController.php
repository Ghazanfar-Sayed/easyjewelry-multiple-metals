<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savedetails) in modals/modalviewdetails.php */
class ModalviewdetailsController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('savedetails')) {
            return back();
        }

        $barcode = (string) $request->input('itemviewdetails');

        DB::transaction(function () use ($request, $barcode) {
            DB::table('tbl_field_inputs')->where('barcode', $barcode)->delete();

            foreach ($request->post() as $key => $value) {
                if (strpos($key, 'viewdetails_') === 0) {
                    // Extract the field ID from the name
                    $field_id = str_replace('viewdetails_', '', $key);

                    if ($value != '') {
                        // If the entry doesn't exist, insert a new value
                        DB::table('tbl_field_inputs')->insert([
                            'field_id' => $field_id,
                            'value' => $value,
                            'barcode' => $barcode,
                        ]);
                    }
                }
            }
        });

        return back();
    }
}
