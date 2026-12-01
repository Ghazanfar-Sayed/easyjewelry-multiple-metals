<?php

namespace App\Http\Middleware;

use App\Support\LegacyAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page permission of a Classic route, for its panel twin under /admin/print/*, /admin/download/*:
 * `->middleware(EnsureLegacyPageAllowed::class.':vatreturnfile')` lets through whoever the Classic
 * /vatreturnfile lets through (EnsureAllowedUrl: role 1, or a role whose tbl_role.allowedurls lists the
 * legacy page, aliases included), and answers 403 instead of the Classic redirect to "/".
 */
class EnsureLegacyPageAllowed
{
    public function handle(Request $request, Closure $next, string $page): Response
    {
        abort_unless(LegacyAccess::allows(EnsureAllowedUrl::legacyPages($page)), 403);

        return $next($request);
    }
}
