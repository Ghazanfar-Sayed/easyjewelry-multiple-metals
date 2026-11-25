<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PORT-ERA ADDITION: "Save & New" / "Save & Close" on the repeat-entry forms (Quickbook style).
 *
 * The legacy forms had one Save button that went on to the voucher or the list. Receipts, payments,
 * metal issues, transfers, cheques and journals are usually keyed in a row from a stack of papers,
 * so the form now has two buttons (resources/views/partials/save-buttons.blade.php):
 *
 *  - Save & Close (Ctrl+S, also Enter): saves and goes where the legacy Save went (unchanged);
 *  - Save & New (Ctrl+Shift+S): saves and opens the same form again, empty, with a notice that
 *    links to the saved document (view / print).
 *
 * The buttons fill the hidden FIELD; the controller asks redirect() after a successful save and
 * falls back to its legacy response when it returns null.
 */
class SaveAndNew
{
    public const FIELD = 'after_save';

    public const NEW = 'new';

    public const CLOSE = 'close';

    /** The flash key the Classic layout shows the notice from (partials/swal.blade.php). */
    public const NOTICE = 'saved_notice';

    public static function wantsNew(Request $request): bool
    {
        return $request->input(self::FIELD) === self::NEW;
    }

    /**
     * Save & New: back to the empty form ($newUrl, keep its branch / kind query) with a notice
     * "$message" that links to $viewUrl. Save & Close (or no choice): null, the caller answers as before.
     */
    public static function redirect(Request $request, string $newUrl, string $message, ?string $viewUrl = null, string $viewLabel = 'View / Print'): ?RedirectResponse
    {
        if (! self::wantsNew($request)) {
            return null;
        }

        return redirect($newUrl)->with(self::NOTICE, array_filter([
            'text' => $message,
            'url' => $viewUrl,
            'link' => $viewUrl ? $viewLabel : null,
        ]));
    }
}
