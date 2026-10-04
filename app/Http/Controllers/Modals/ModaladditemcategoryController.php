<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveadditemcategory) of modals/modaladditemcategory (new, no legacy file). */
class ModaladditemcategoryController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameadditemcategory'));

        if (! $request->has('saveadditemcategory') || $name === '') {
            return back();
        }

        try {
            DB::table('tbl_item_category')->insert(['name' => $name]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Category ');
        }

        return back();
    }
}
