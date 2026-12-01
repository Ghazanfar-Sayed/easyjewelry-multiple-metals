<?php

use App\Http\Middleware\ClassicUiSwitch;
use App\Http\Middleware\EnsureAllowedUrl;
use App\Http\Middleware\EnsureFreshEdit;
use App\Http\Middleware\EnsureIpAllowed;
use App\Http\Middleware\EnsureModalPermission;
use App\Http\Middleware\EnsureNotVoided;
use App\Http\Middleware\EnsureOpenPeriod;
use App\Http\Middleware\EnsurePasswordCurrent;
use App\Http\Middleware\EnsureSingleSave;
use App\Http\Middleware\EnsureTwoFactorSetUp;
use App\Http\Middleware\Housekeeping;
use App\Support\ClassicUi;
use Filament\Facades\Filament;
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
            'twofactor.setup' => EnsureTwoFactorSetUp::class,
            'password.current' => EnsurePasswordCurrent::class,
        ]);

        // IP Blocking (Settings > IP Blocking): runs first, for every request incl. login and Filament
        $middleware->prepend(EnsureIpAllowed::class);

        // concurrent edit protection: the edit forms of App\Support\EditGuardRules
        $middleware->appendToGroup('web', EnsureFreshEdit::class);

        // one save per opened create form: the forms of App\Support\FormOnceRules
        $middleware->appendToGroup('web', EnsureSingleSave::class);

        // FTA plan R1.6: a voided document is not edited (the classic edit pages of EnsureNotVoided::PATHS)
        $middleware->appendToGroup('web', EnsureNotVoided::class);

        // Settings > General > Classic UI switched off: Classic pages go to their panel page (App\Support\ClassicUi)
        $middleware->appendToGroup('web', ClassicUiSwitch::class);

        // Unauthenticated users go to the login page (index.php in the old app); a panel URL that
        // carries plain `auth` (the /admin/print/* sheets) to the panel's login, which brings the user
        // back to it (url.intended) once signed in.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*') || ! ClassicUi::enabled()
            ? (string) Filament::getPanel('admin')->getLoginUrl()
            : '/');
        $middleware->redirectUsersTo(fn () => '/dailyreport');

        // Shopify webhooks are signed with an HMAC, not a CSRF token.
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // the backup key of an uploaded backup (Settings > Backup) is never put back into the session
        $exceptions->dontFlash(['backupkey']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
