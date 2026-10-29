<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\VatCode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveaddvatcode) of modals/modaladdvatcode (new, no legacy file). */
class ModaladdvatcodeController extends Controller
{
    public function store(Request $request)
    {
        $fields = VatCode::fieldsFrom($request, 'addvatcode');

        if (! $request->has('saveaddvatcode') || $fields === null) {
            return back();
        }

        try {
            DB::table('tbl_vat_code')->insert($fields);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate VAT Code ');
        }

        return back();
    }
}
