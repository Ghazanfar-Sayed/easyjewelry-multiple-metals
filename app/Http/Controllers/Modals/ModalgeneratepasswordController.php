<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Port of the POST handler (savegeneratedpassword) in modals/modalgeneratepassword.php */
class ModalgeneratepasswordController extends Controller
{
    public function store(Request $request)
    {
        if (! Role::mayManageUser(DB::table('tbl_user')->where('userid', (int) $request->input('useridforpassword'))->value('role'))) {
            return swal_redirect('Not allowed !', 'Only an admin can change the password of an admin user.');
        }

        // password_hash(..., PASSWORD_DEFAULT) -> bcrypt, same as Hash::make()
        DB::table('tbl_user')
            ->where('userid', (int) $request->input('useridforpassword'))
            ->update(['password' => Hash::make((string) $request->input('password'))]);

        TwoFactor::forgetDevices((int) $request->input('useridforpassword'));

        return back();
    }
}
