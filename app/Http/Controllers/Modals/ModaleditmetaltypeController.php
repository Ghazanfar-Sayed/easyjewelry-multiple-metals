<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveeditmetaltype) of modals/modaleditmetaltype (new, no legacy file); Gold keeps rate 0 (karat rates). */
class ModaleditmetaltypeController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameeditmetaltype'));
        $id = (int) $request->input('editmetaltypeid');

        if (! $request->has('saveeditmetaltype') || $name === '') {
            return back();
        }

        try {
            DB::table('tbl_metal_type')->where('id', $id)->update([
                'name' => $name,
                'rate' => $id === Metal::GOLD ? 0 : max(0, (float) $request->input('rateeditmetaltype')),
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
