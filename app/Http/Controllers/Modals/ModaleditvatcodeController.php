<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\VatCode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveeditvatcode) of modals/modaleditvatcode (new, no legacy file); the items of the code follow a rate change. */
class ModaleditvatcodeController extends Controller
{
    public function store(Request $request)
    {
        $fields = VatCode::fieldsFrom($request, 'editvatcode');
        $id = (int) $request->input('editvatcodeid');

        if (! $request->has('saveeditvatcode') || $fields === null) {
            return back();
        }

        // an FTA code keeps its code: saved lines refer to it (FTA plan F4)
        if (VatCode::isFtaCode(DB::table('tbl_vat_code')->where('id', $id)->value('code'))) {
            unset($fields['code']);
        }

        try {
            DB::table('tbl_vat_code')->where('id', $id)->update($fields);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate VAT Code ');
        }

        VatCode::syncItems($id);

        return back();
    }
}
