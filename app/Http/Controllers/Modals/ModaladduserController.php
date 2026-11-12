<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\PasswordPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveadduser) in modals/modaladduser.php */
class ModaladduserController extends Controller
{
    public function store(Request $request)
    {
        if (! Role::mayManageUser($request->input('roleadduser'))) {
            return swal_redirect('Not allowed !', 'Only an admin can create an admin user.');
        }

        // FTA plan F18: the policy's rules; the user changes it at the first sign-in
        $password = (string) $request->input('passwordadduser');
        $newUser = (object) ['username' => $request->input('usernameadduser'), 'useremail' => $request->input('useremailadduser')];
        if (($errors = PasswordPolicy::errors($password, $newUser)) !== []) {
            return swal_redirect('Please try again !', implode(' ', $errors));
        }
        $color = '#000000';

        try {
            DB::table('tbl_user')->insert(PasswordPolicy::columns($password, true) + [
                'username' => (string) $request->input('usernameadduser'),
                'useremail' => strtolower((string) $request->input('useremailadduser')),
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
