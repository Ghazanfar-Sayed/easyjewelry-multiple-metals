<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TwoFactor;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users of a role that must use two-factor authentication (config legacy.two_factor.required_roles,
 * default admins) are sent to Filament's "set up two-factor" page until they have switched on the
 * authenticator app or the e-mailed code; everybody else passes. After setup the page's Continue
 * button returns to the page they asked for (redirect()->guest() / intended()).
 *
 * Used for the Classic routes (alias "twofactor.setup") and as the panel's
 * multiFactorAuthenticationRequiredMiddlewareName — Filament picks that middleware when the
 * routes are registered, so "required" there is panel-wide and this class decides per user.
 */
class EnsureTwoFactorSetUp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! TwoFactor::enabled() || ! $user->mustUseTwoFactor() || $user->hasTwoFactorEnabled()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Set up two-factor authentication first.');
        }

        return redirect()->guest(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
    }
}
