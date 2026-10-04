<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveedituser) in modals/modaledituser.php */
class ModaledituserController extends Controller
{
    public function store(Request $request)
    {
        $edituserid = (int) $request->input('edituserid');
        $useremail = strtolower((string) $request->input('useremailedituser'));

        if (! Role::mayManageUser(DB::table('tbl_user')->where('userid', $edituserid)->value('role'))
            || ! Role::mayManageUser($request->input('roleedituser'))) {
            return swal_redirect('Not allowed !', 'Only an admin can change an admin user or give the Admin role.');
        }

        // Legacy fetched the user row before updating (the row itself was unused).
        DB::table('tbl_user')->where('userid', $edituserid)->first();

        try {
            DB::table('tbl_user')
                ->where('userid', $edituserid)
                ->update([
                    'username' => (string) $request->input('usernameedituser'),
                    'useremail' => $useremail,
                    'branch' => (string) $request->input('branchedituser'),
                    'role' => (string) $request->input('roleedituser'),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Name or Email');
        }

        // Drop the "remember me" tokens of the edited account so it must log in again.
        DB::table('tbl_token_auth')->where('username', $useremail)->delete();

        return back();
    }
}
