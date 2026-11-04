<?php

namespace App\Http\Middleware;

use App\Models\Party;
use App\Services\BackupService;
use App\Services\ShopifyService;
use App\Support\EditGuard;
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

            // includes/branchlimit.php — never keep more branches than the licence allows.
            $limit = (int) config('legacy.branch_limit', 4);
            $keep = DB::table('tbl_branch')->orderBy('id')->limit($limit)->pluck('id');
            foreach (DB::table('tbl_branch')->whereNotIn('id', $keep)->pluck('id') as $extra) {
                Party::removeUntouchedShareholder($extra);
            }
            DB::table('tbl_branch')->whereNotIn('id', $keep)->delete();

            // edit forms nobody has had open for a day (App\Support\EditGuard)
            EditGuard::prune();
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
