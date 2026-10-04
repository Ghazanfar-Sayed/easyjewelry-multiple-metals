<?php

namespace App\Http\Controllers\Pages;

use App\Models\Role;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Users > Roles (classic UI): the roles, how many active users have each and what they may do,
 * with Edit (editrole) and Delete. Admin only - the same screen as the panel's Users > Roles.
 */
class ViewrolesController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::role() != Role::ADMIN) {
            return redirect('/');
        }

        $roles = Role::query()
            ->withCount(['users' => fn ($query) => $query->where('deleted', 0)])
            ->orderBy('id')
            ->get();

        return view('pages.viewroles', compact('roles'));
    }

    /** Delete button: deleterole=<id>. Built-in roles and roles that active users have are kept. */
    public function store(Request $request)
    {
        if (Legacy::role() != Role::ADMIN) {
            return redirect('/');
        }

        $role = Role::find((int) $request->input('deleterole'));

        if ($role) {
            if ($reason = $role->deleteBlockedReason()) {
                return swal_redirect('Cannot delete the role !', $reason);
            }

            $role->delete();
        }

        return redirect('/viewroles');
    }
}
