<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (savegeneratedpassword) in modals/modalgeneratepassword.php */
class ModalgeneratepasswordController extends Controller
{
    public function store(Request $request)
    {
        if (! Role::mayManageUser(DB::table('tbl_user')->where('userid', (int) $request->input('useridforpassword'))->value('role'))) {
            return swal_redirect('Not allowed !', 'Only an admin can change the password of an admin user.');
        }

        // FTA plan F18: the policy's rules; the user changes it at the next sign-in
        $user = DB::table('tbl_user')->where('userid', (int) $request->input('useridforpassword'))->first();
        if (! $user) {
            return back();
        }
        if (($errors = PasswordPolicy::errors((string) $request->input('password'), $user)) !== []) {
            return swal_redirect('Please try again !', implode(' ', $errors));
        }
        PasswordPolicy::set((int) $user->userid, (string) $request->input('password'), true);

        TwoFactor::forgetDevices((int) $request->input('useridforpassword'));

        return back();
    }
}
