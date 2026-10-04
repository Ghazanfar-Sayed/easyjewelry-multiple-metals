<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Port of the POST handler (saveadduser) in modals/modaladduser.php */
class ModaladduserController extends Controller
{
    public function store(Request $request)
    {
        if (! Role::mayManageUser($request->input('roleadduser'))) {
            return swal_redirect('Not allowed !', 'Only an admin can create an admin user.');
        }

        // password_hash(..., PASSWORD_DEFAULT) -> bcrypt, same as Hash::make()
        $password = Hash::make((string) $request->input('passwordadduser'));
        $color = '#000000';

        try {
            DB::table('tbl_user')->insert([
                'username' => (string) $request->input('usernameadduser'),
                'useremail' => strtolower((string) $request->input('useremailadduser')),
                'password' => $password,
                'color' => $color,
                'branch' => (string) $request->input('branchadduser'),
                'role' => (string) $request->input('roleadduser'),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate User');
        }

        return back();
    }
}
