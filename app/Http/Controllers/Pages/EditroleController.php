<?php

namespace App\Http\Controllers\Pages;

use App\Models\Role;
use App\Support\Legacy;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * New / Edit Role (classic UI, /editrole[?id=]): the name and the permissions - Resources (View,
 * Create, Edit, Delete, Print per resource), Pages and Special - like the panel's role form.
 * Saving writes tbl_role_permission and rewrites tbl_role.allowedurls (Role::syncPermissions()).
 * Admin only.
 */
class EditroleController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::role() != Role::ADMIN) {
            return redirect('/');
        }

        $role = null;
        if ($request->filled('id')) {
            $role = Role::find((int) $request->query('id'));
            if (! $role) {
                return redirect('/viewroles');
            }
        }

        $stored = $role?->permissionNames() ?? [];

        // After a failed save, show what was ticked instead of what is stored.
        $form = $request->session()->hasOldInput()
            ? [
                'resources' => (array) old('resources', []),
                'pages' => (array) old('pages', []),
                'special' => (array) old('special', []),
            ]
            : Permissions::toForm($stored);

        $pageOptions = Permissions::pageOptions($stored);

        return view('pages.editrole', compact('role', 'form', 'pageOptions'));
    }

    public function store(Request $request)
    {
        if (Legacy::role() != Role::ADMIN) {
            return redirect('/');
        }

        $role = null;
        if ($request->filled('roleid')) {
            $role = Role::find((int) $request->input('roleid'));
            if (! $role) {
                return redirect('/viewroles');
            }
        }

        $name = trim((string) $request->input('rolename'));

        if ($name === '' || mb_strlen($name) > 50) {
            return $this->failed('Enter a role name of 50 characters at most');
        }
        if (Role::where('name', $name)->when($role, fn ($query) => $query->where('id', '<>', $role->id))->exists()) {
            return $this->failed('Duplicate Role');
        }

        $permissions = Permissions::fromForm([
            'resources' => (array) $request->input('resources', []),
            'pages' => (array) $request->input('pages', []),
            'special' => (array) $request->input('special', []),
        ]);

        DB::transaction(function () use (&$role, $name, $permissions) {
            $role ??= Role::create(['name' => $name, 'allowedurls' => '']);
            $role->update(['name' => $name]);
            $role->syncPermissions($permissions);
        });

        return redirect('/viewroles');
    }

    /** Back to the form with what was typed / ticked and the legacy-style error popup. */
    protected function failed(string $text)
    {
        return back()->withInput()->with('swal', ['title' => 'Please try again !', 'text' => $text, 'icon' => 'error']);
    }
}
