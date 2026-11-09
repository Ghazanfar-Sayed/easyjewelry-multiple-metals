<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\TwoFactor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Port of the POST handler (btnupdatepassword) in modals/modalchangepassword.php */
class ModalchangepasswordController extends Controller
{
    public function store(Request $request)
    {
        $oldpassword_txt = (string) $request->input('txtoldpass');
        $newpassword_txt = (string) $request->input('txtnewpass');
        $confpassword_txt = (string) $request->input('txtconfpass');
        $confpassword_txt1 = Hash::make($confpassword_txt);

        $userid = Legacy::userId();

        $row = DB::table('tbl_user')->where('userid', $userid)->first();
        $password_db = (string) ($row->password ?? '');

        // password_verify() on the stored bcrypt hash
        if (Hash::check($oldpassword_txt, $password_db)) {
            if ($newpassword_txt == $confpassword_txt) {
                try {
                    DB::table('tbl_user')
                        ->where('userid', $userid)
                        ->update(['password' => $confpassword_txt1]);
                    // A new password: every remembered browser asks for the two-factor code again.
                    TwoFactor::forgetDevices((int) $userid);
                } catch (QueryException) {
                    return swal_redirect('Please try again! ', 'Failed To Update');
                }

                return back();
            }

            return swal_redirect('Please try again! ', 'Failed To Update');
        }

        return swal_redirect('Please try again! ', 'Failed To Update');
    }
}
