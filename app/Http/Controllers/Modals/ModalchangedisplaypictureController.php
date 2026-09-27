<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (savedisplaypicure) in modals/modalchangedisplaypicture.php:
 * the uploaded file replaces public/assets/userdp/<dppicid>.jpeg with a new
 * random 9-digit id (the extension is enforced client side, as in the legacy modal).
 */
class ModalchangedisplaypictureController extends Controller
{
    public function store(Request $request)
    {
        $upload = $request->file('displaypicture');

        if ($upload && $upload->getClientOriginalName() != '') {
            $userid = Legacy::userId();
            $rowuser = DB::table('tbl_user')->where('userid', $userid)->first();

            // unlink("assets/userdp/<old id>.jpeg")
            $old = public_path('assets/userdp/'.($rowuser->dppicid ?? '').'.jpeg');
            if (($rowuser->dppicid ?? '') !== '' && is_file($old)) {
                @unlink($old);
            }

            $random_number = generaterandomnumber(9);

            // move_uploaded_file(..., "assets/userdp/<random>.jpeg")
            if ($upload->isValid() && $upload->move(public_path('assets/userdp'), $random_number.'.jpeg')) {
                DB::table('tbl_user')
                    ->where('userid', $userid)
                    ->update(['dppicid' => $random_number]);

                return back();
            }
        }

        // Legacy fell through and re-rendered the page when nothing was uploaded.
        return back();
    }
}
