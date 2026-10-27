<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveaddmetaltype) of modals/modaladdmetaltype (new, no legacy file). */
class ModaladdmetaltypeController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameaddmetaltype'));

        if (! $request->has('saveaddmetaltype') || $name === '') {
            return back();
        }

        try {
            DB::table('tbl_metal_type')->insert([
                'name' => $name,
                'rate' => max(0, (float) $request->input('rateaddmetaltype')),
                'editor' => Legacy::userId(),
                'edited_at' => now(),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Metal Type ');
        }

        Metal::flush();

        return back();
    }
}
