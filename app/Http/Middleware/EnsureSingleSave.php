<?php

namespace App\Http\Middleware;

use App\Support\FormOnce;
use App\Support\FormOnceRules;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * PORT-ERA ADDITION: a Classic form that creates something (App\Support\FormOnceRules) is saved once
 * per opened form; a second click on Save saves nothing and goes where the first save went
 * (App\Support\FormOnce has the whole story).
 *
 * The save counts as done when the page wrote rows that were not rolled back and answered without an
 * error (no error status, no validation errors, no error or warning SweetAlert). Otherwise the token is
 * given back and the same form can be posted again. A page that records its own result
 * (FormOnce::done(), e.g. "Bill #N") is left to it.
 */
class EnsureSingleSave
{
    /** Tables whose writes are not the document: the cache and session stores. */
    protected const IGNORED = '~^\s*(insert|update)\s+(ignore\s+)?(into\s+)?`?(cache|cache_locks|sessions|jobs|failed_jobs)`?[\s(]~i';

    protected static ?array $writes = null;

    public function handle(Request $request, Closure $next): Response
    {
        $rule = FormOnceRules::for($request);
        if ($rule === null) {
            return $next($request);
        }
        [$form, $label, $list] = $rule;

        if ($repeat = FormOnce::repeat($request, $form, $list)) {
            return $repeat;
        }
        if (! FormOnce::claimed()) {
            // no token (a page opened before this guard): saves as before
            return $next($request);
        }

        self::listen();
        self::$writes = ['count' => 0, 'mark' => 0, 'base' => DB::transactionLevel()];

        try {
            $response = $next($request);
        } finally {
            $written = self::$writes['count'];
            self::$writes = null;
        }

        if (FormOnce::claimed()) {
            if ($written > 0 && self::succeeded($request, $response)) {
                FormOnce::done($label, $response instanceof RedirectResponse ? $response->getTargetUrl() : url($list ?? '/'));
            } else {
                FormOnce::release();
            }
        }

        return $response;
    }

    protected static function succeeded(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400 || ! $request->hasSession()) {
            return $response->getStatusCode() < 400;
        }

        $session = $request->session();
        $flashed = (array) $session->get('_flash.new', []);
        if (in_array('errors', $flashed, true)) {
            return false;
        }
        if (in_array('swal', $flashed, true)) {
            $icon = $session->get('swal')['icon'] ?? 'error';

            return ! in_array($icon, ['error', 'warning'], true);
        }

        return true;
    }

    /** Counts the rows the save writes; a rollback of its outer transaction takes them back. */
    protected static function listen(): void
    {
        // once per application (a test boots a new one for every test)
        if (app()->bound('ej.single-save.listening')) {
            return;
        }
        app()->instance('ej.single-save.listening', true);

        DB::listen(function (QueryExecuted $query) {
            if (self::$writes !== null && preg_match('~^\s*(insert|update|replace)\b~i', $query->sql) && ! preg_match(self::IGNORED, $query->sql)) {
                self::$writes['count']++;
            }
        });
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) {
            if (self::$writes !== null && $event->connection->transactionLevel() === self::$writes['base'] + 1) {
                self::$writes['mark'] = self::$writes['count'];
            }
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event) {
            if (self::$writes !== null && $event->connection->transactionLevel() === self::$writes['base']) {
                self::$writes['count'] = self::$writes['mark'];
            }
        });
    }
}
