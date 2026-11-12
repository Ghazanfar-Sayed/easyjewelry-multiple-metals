<?php

namespace App\Http\Middleware;

use App\Services\BackupService;
use App\Services\ShopifyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The legacy header ran several maintenance jobs on every page load
 * (includes/backup.php, deletetokenauth.php, branchlimit.php and
 * includes/shopifysync.php). They run here after the response has been sent
 * so pages stay fast. The same jobs are also scheduled in routes/console.php.
 */
class Housekeeping
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->user()) {
            return;
        }

        try {
            // includes/deletetokenauth.php
            DB::table('tbl_token_auth')->where('is_expired', 1)->delete();

            // includes/branchlimit.php deleted every branch above the licence limit (and its untouched
            // shareholder) on each page load. FTA plan F20 (the user's decision, 2026-11-12): records are
            // never purged automatically — a branch above the limit is kept; adding one is refused where
            // branches are added (BranchResource::limitReached()), and one already there is only logged.
            $limit = (int) config('legacy.branch_limit', 4);
            $surplus = DB::table('tbl_branch')->count() - $limit;
            if ($surplus > 0) {
                Log::warning('There are '.$surplus.' branch(es) above the licence limit of '.$limit.'; they are kept.');
            }
        } catch (Throwable $e) {
            Log::warning('Housekeeping failed: '.$e->getMessage());
        }

        try {
            app(BackupService::class)->runIfDue();
        } catch (Throwable $e) {
            Log::warning('Scheduled backup failed: '.$e->getMessage());
        }

        try {
            app(ShopifyService::class)->pushAvailabilityChanges();
        } catch (Throwable $e) {
            Log::warning('Shopify availability sync failed: '.$e->getMessage());
        }
    }
}
