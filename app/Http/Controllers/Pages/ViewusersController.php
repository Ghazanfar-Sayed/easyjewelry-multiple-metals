<?php

namespace App\Http\Controllers\Pages;

use App\Models\Role;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewusers.php — "Users" list with generate-password / edit / delete. */
class ViewusersController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $userid = Legacy::userId();

        $rows = [];

        // NB: the legacy loop variable was $rowuser; renamed to avoid shadowing the shared auth-user $rowuser in the view
        foreach (branch_scope(DB::table('tbl_user'), 'branch', $sessionbranch)->get() as $rowlistuser) {
            $sameuserdisabled = '';

            if ($rowlistuser->userid == $userid) {
                $sameuserdisabled = 'disabled';
            }

            $deleteddisabled = '';

            // Only an admin may change an admin account (Role::mayManageUser).
            $admindisabled = Role::mayManageUser($rowlistuser->role) ? '' : 'disabled';
            $status = "<font color='green'><b>Active</b></font";

            if ($rowlistuser->deleted == 1) {
                $status = "<font color='red'><b>Deleted</b></font";
                $deleteddisabled = 'disabled';
            }

            // Port-era: two-factor on (App\Support\TwoFactor); reset it from the panel's Users list.
            $twofactor = filled($rowlistuser->app_authentication_secret ?? null) || (int) ($rowlistuser->has_email_authentication ?? 0) === 1;

            if (fetchbranchname($rowlistuser->branch) == '') {
                $branch = 'All';
            } else {
                $branch = fetchbranchname($rowlistuser->branch);
            }

            $rows[] = [
                'user' => $rowlistuser,
                'sameuserdisabled' => $sameuserdisabled,
                'deleteddisabled' => $deleteddisabled,
                'admindisabled' => $admindisabled,
                'status' => $status,
                'twofactor' => $twofactor,
                'branch' => $branch,
            ];
        }

        return view('pages.viewusers', compact('rows'));
    }
}
