<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\PasswordPolicy;
use Illuminate\Http\Request;

/**
 * FTA plan F18: the forced password change (App\Http\Middleware\EnsurePasswordCurrent sends a user here
 * when an administrator gave the password or it expired). The form posts to the classic change-password
 * handler (Modals\ModalchangepasswordController) with `forced`, which applies the policy.
 */
class ChangePasswordController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        if (! PasswordPolicy::mustChange($user)) {
            return Legacy::homeRedirect();
        }

        return view('auth.changepassword', [
            'reason' => PasswordPolicy::reason($user),
            'rules' => PasswordPolicy::describe(),
        ]);
    }
}
