<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveedititemcategory) of modals/modaledititemcategory (new, no legacy file). */
class ModaledititemcategoryController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameedititemcategory'));

        if (! $request->has('saveedititemcategory') || $name === '') {
            return back();
        }

        try {
            DB::table('tbl_item_category')->where('id', (int) $request->input('edititemcategoryid'))->update(['name' => $name]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Category ');
        }

        return back();
    }
}
