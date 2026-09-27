<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savesalesfixing) in modals/modalsalesfixing.php */
class ModalsalesfixingController extends Controller
{
    public function store(Request $request)
    {
        DB::table('tbl_sold_metal_fixing')->insert([
            'date' => todbdate($request->input('datesalesfixing'), '1970-01-01'),
            'party' => (int) $request->input('partysalesfixing'),
            'reference' => (string) $request->input('referencesalesfixing', ''),
            'rate' => (float) $request->input('metalozratesalesfixing', 0),
            'quantity' => (float) $request->input('quantitysalesfixing', 0),
            'amount' => (float) $request->input('totalsalesfixing', 0),
            'creator' => Legacy::userId(),
            // legacy: //$insert->bindParam(':branch',$_POST['branchsalesfixing']); (commented out)
        ]);

        // legacy: header('Location: '.$_SERVER['REQUEST_URI']);
        return back();
    }
}
