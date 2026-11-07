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
 * the edit page with a SweetAlert. Another user's open, locked form (EditGuard edit lock) refuses
 * the save, and an ajaxdelete of it, the same way. Runs on every web request (bootstrap/app.php) so no edit route
 * can miss it; EditGuardRules decides what it checks. The document's lock (EditGuard::guard()) is held until the request
 * ends, so the controller's save cannot interleave with another one.
 */
class EnsureFreshEdit
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');

        // a delete of a document somebody else is editing waits until they are done
        if ($path === 'ajax/ajaxdelete') {
            try {
                foreach (EditGuardRules::deleteDocs((int) $request->input('type')) as $doc) {
                    EditGuard::guardLock($doc, (int) $request->input('id'), null, 'It was not deleted.');
                }
            } catch (EditConflictException $e) {
                return response()->json(['conflict' => true, 'title' => 'Not deleted !', 'message' => $e->getMessage()], 409);
            }

            return $next($request);
        }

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
