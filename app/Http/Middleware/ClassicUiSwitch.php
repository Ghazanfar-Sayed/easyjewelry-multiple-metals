<?php

namespace App\Http\Middleware;

use App\Support\ClassicUi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Settings > General > Classic UI switched off (App\Support\ClassicUi): a Classic page opened with GET
 * goes to its panel page (a bookmark or an old link still lands in the right place); a Classic form
 * post or AJAX call is refused (404), because only the panel saves. With the setting on: nothing.
 */
class ClassicUiSwitch
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ClassicUi::enabled() || ! ClassicUi::isClassicRoute($request->route())) {
            return $next($request);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->to(ClassicUi::redirectFor($request));
        }

        abort(404);
    }
}
