<?php

namespace App\Http\Middleware;

use App\Support\LegacyAccess;
use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The classic modal forms post to /modals/<name>. The legacy handlers trusted the page to hide the
 * buttons; this checks the role permission of each one (Permissions::MODALS, e.g. modaleditparty
 * needs party.edit). Modals that are not listed (own password, picture, attachments) pass.
 */
class EnsureModalPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = preg_replace('/^modals\./', '', (string) $request->route()?->getName());
        $permission = Permissions::MODALS[$name][1] ?? null;

        if ($permission !== null && ! LegacyAccess::can($permission)) {
            return swal_redirect('Not allowed !', 'Your role does not have the permission for this.');
        }

        return $next($request);
    }
}
