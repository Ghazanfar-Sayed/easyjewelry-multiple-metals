<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Port of the POST handler (btnupdatepassword) in modals/modalchangepassword.php — also the forced
 * change of /changepassword (FTA plan F18: the new password follows App\Support\PasswordPolicy).
 */
class ModalchangepasswordController extends Controller
{
    public function store(Request $request)
    {
        $oldpassword_txt = (string) $request->input('txtoldpass');
        $newpassword_txt = (string) $request->input('txtnewpass');
        $confpassword_txt = (string) $request->input('txtconfpass');

        $userid = Legacy::userId();
        $row = DB::table('tbl_user')->where('userid', $userid)->first();

        // password_verify() on the stored bcrypt hash
        if (! $row || ! Hash::check($oldpassword_txt, (string) $row->password)) {
            return swal_redirect('Please try again! ', 'Failed To Update: the current password is wrong.');
        }
        if ($newpassword_txt !== $confpassword_txt) {
            return swal_redirect('Please try again! ', 'Failed To Update: the new passwords do not match.');
        }
        if (($errors = PasswordPolicy::errors($newpassword_txt, $row)) !== []) {
            return swal_redirect('Please try again! ', implode(' ', $errors));
        }

        try {
            PasswordPolicy::set((int) $userid, $newpassword_txt, false);
            // A new password: every remembered browser asks for the two-factor code again.
            TwoFactor::forgetDevices((int) $userid);
        } catch (QueryException) {
            return swal_redirect('Please try again! ', 'Failed To Update');
        }

        return $request->input('forced') ? Legacy::homeRedirect() : back();
    }
}
