<?php

namespace App\Http\Middleware;

use App\Support\PasswordPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FTA plan F18: a user whose password was given by an administrator (new user, reset) or has expired
 * (App\Support\PasswordPolicy) goes to /changepassword first; nothing else opens until it is changed.
 * Used for the Classic routes (alias "password.current") and the panel's auth middleware.
 */
class EnsurePasswordCurrent
{
    /** Paths that stay open: the change itself and signing out. */
    public const OPEN = ['changepassword', 'modals/modalchangepassword', 'signout', 'logout', 'admin/logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! PasswordPolicy::mustChange($user) || in_array(trim($request->path(), '/'), self::OPEN, true)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(403, 'Change your password first.');
        }

        return redirect('/changepassword');
    }
}
