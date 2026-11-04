<?php

namespace App\Http\Middleware;

use App\Exceptions\EditConflictException;
use App\Support\EditGuard;
use App\Support\EditGuardRules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Concurrent edit protection on the classic UI: the save of an edit form of EditGuardRules goes
 * through only when the document is unchanged since the form opened (its _edit_token, rendered by
 * <x-edit-guard>). Otherwise the ajax writers answer 409 and the forms go back to a fresh copy of
 * the edit page with a SweetAlert. Runs on every web request (bootstrap/app.php) so no edit route
 * can miss it; EditGuardRules decides what it checks. The document's lock (EditGuard::guard()) is held until the request
 * ends, so the controller's save cannot interleave with another one.
 */
class EnsureFreshEdit
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        $rule = EditGuardRules::rule($path);

        if ($rule === null || ! in_array($request->method(), $rule['methods'] ?? ['POST'], true)) {
            return $next($request);
        }

        try {
            foreach (EditGuardRules::targets($rule, $request->input(), $request->query()) as [$id, $token]) {
                EditGuard::guard($rule['doc'], $id, $token);
            }
        } catch (EditConflictException $e) {
            if (str_starts_with($path, 'ajax/') || $request->ajax() || $request->expectsJson()) {
                return response()->json(['conflict' => true, 'title' => EditConflictException::TITLE, 'message' => $e->getMessage()], 409);
            }

            // back to the page the form is on (the edit page / the list a modal opened from), which
            // shows the stored data again
            return swal_redirect(EditConflictException::TITLE, $e->getMessage(), 'warning');
        }

        $response = $next($request);

        // the saved form is closed: drop its presence row
        foreach (EditGuardRules::targets($rule, $request->input(), $request->query()) as [$id]) {
            EditGuard::leave($rule['doc'], $id);
        }

        return $response;
    }
}
