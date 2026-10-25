<?php

use App\Http\Middleware\EnsureAllowedUrl;
use App\Http\Middleware\EnsureModalPermission;
use App\Http\Middleware\EnsureOpenPeriod;
use App\Http\Middleware\Housekeeping;
use App\Support\GoldLedger\LedgerRefusedException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'allowed.url' => EnsureAllowedUrl::class,
            'housekeeping' => Housekeeping::class,
            'modal.permission' => EnsureModalPermission::class,
            'closing.date' => EnsureOpenPeriod::class,
        ]);

        // Unauthenticated users go to the login page (index.php in the old app).
        $middleware->redirectGuestsTo(fn () => '/');
        $middleware->redirectUsersTo(fn () => '/dailyreport');

        // Shopify webhooks are signed with an HMAC, not a CSRF token.
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Gold ledger (README "Gold ledger"): once the ledger is live, a document it refuses throws out
        // of the writer's transaction (nothing is saved). Classic pages get the same answers as a
        // closed period (EnsureOpenPeriod): ajax writers a JSON 422 the layout shows
        // (partials/ledger-refusal), forms a redirect back with a SweetAlert (partials/swal).
        // a refusal is the ledger's answer to the user, not an error of the application
        $exceptions->dontReport(LedgerRefusedException::class);

        $exceptions->render(function (LedgerRefusedException $e, Request $request) {
            if ($request->hasHeader('X-Livewire')) {
                return null; // Filament reports it itself (App\Filament\Support\ReportsLedgerRefusal)
            }

            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['ledger' => true, 'title' => $e->title, 'message' => $e->getMessage()], 422);
            }

            return swal_redirect($e->title, $e->getMessage())
                ->withInput($request->except(['_token', 'closing_password']));
        });
    })->create();
