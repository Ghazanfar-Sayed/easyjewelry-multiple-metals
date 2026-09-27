<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Port of the role check in includes/header.php: non-admin roles may only
 * open the pages listed in tbl_role.allowedurls (a comma separated list of
 * legacy file names such as "createinvoice.php"). The Laravel route
 * /createinvoice maps to "createinvoice.php".
 */
class EnsureAllowedUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/');
        }

        if ((int) $user->role === 1) {
            return $next($request);
        }

        $allowed = explode(',', (string) DB::table('tbl_role')->where('id', $user->role)->value('allowedurls'));
        $allowed = array_map('trim', $allowed);

        $path = trim($request->path(), '/');
        $legacyName = ($path === '' ? 'index' : basename($path)).'.php';

        if (! in_array($legacyName, $allowed, true)) {
            return redirect('/');
        }

        return $next($request);
    }
}
