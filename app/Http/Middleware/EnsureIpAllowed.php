<?php

namespace App\Http\Middleware;

use App\Services\IpBlocking\IpBlocker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * IP Blocking (port-era): refuses visitors App\Services\IpBlocking\IpBlocker says no to, before the
 * session starts — the login page, every Classic page / AJAX / modal and the Filament panel alike.
 * config('ipblocking.except') (Shopify webhooks, /up) is never checked. If the check itself breaks
 * (e.g. the tables are not migrated yet) the visitor is let in and the error is reported.
 */
class EnsureIpAllowed
{
    public function __construct(private IpBlocker $blocker) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...(array) config('ipblocking.except', []))) {
            return $next($request);
        }

        $ip = (string) $request->ip();

        try {
            $decision = $this->blocker->decide($ip);
        } catch (Throwable $e) {
            report($e);

            return $next($request);
        }

        if ($decision->allowed) {
            return $next($request);
        }

        $this->blocker->record($request, $decision);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => 'Access from your network is not allowed.', 'ip' => $ip], 403);
        }

        return response()->view('errors.ip-blocked', ['ip' => $ip], 403);
    }
}
