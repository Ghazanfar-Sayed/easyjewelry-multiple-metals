<?php

namespace App\Http\Middleware;

use App\Exceptions\ClosedPeriodException;
use App\Support\ClosingDate;
use App\Support\ClosingDateRules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closing date on the classic UI: a write route of ClosingDateRules::FORMS that touches a closed
 * period (App\Support\ClosingDate) goes through only with the closing-date password in
 * `closing_password` (the page asks for it first — partials/closing-date). Otherwise the ajax
 * writers answer 423 (the layout prompts and re-sends) and the forms go back with a SweetAlert.
 */
class EnsureOpenPeriod
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        $rule = ClosingDateRules::rule($path);

        if ($rule === null || ! in_array($request->method(), $rule['methods'] ?? ['POST'], true)) {
            return $next($request);
        }

        $closing = ClosingDate::instance();

        try {
            $closing->guard(
                ClosingDateRules::checksFor($path, $request->input(), $request->query()),
                $request->filled('closing_password') ? (string) $request->input('closing_password') : null,
            );
        } catch (ClosedPeriodException $e) {
            if (str_starts_with($path, 'ajax/') || $request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'closing' => true,
                    'title' => ClosedPeriodException::TITLE,
                    'message' => $e->getMessage(),
                    // a filed VAT period (FTA plan F16) cannot be opened: nothing to ask
                    'passwordSet' => $closing->passwordSet() && empty($e->blocking['filed']),
                ], 423);
            }

            return swal_redirect(ClosedPeriodException::TITLE, $e->getMessage())
                ->withInput($request->except(['_token', 'closing_password']));
        }

        return $next($request);
    }
}
