<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * PORT-ERA ADDITION: one save per opened form (Classic pages).
 *
 * A double click on Save (or on Next, which clicks Save) posted the same Enter Bill form twice. Both
 * requests were saved: the second found the bill number of the page taken and BillNumber::take()
 * gave it the next one, so the purchase was entered twice under two numbers.
 *
 * The form carries a one-time token (field()). The first request with it claims it with an atomic
 * Cache::add() (file and database stores lock for it) and saves; done() records where it went. A
 * repeat with the same token saves nothing: it waits for the first request and is sent to the same
 * page, with a note that the document was saved once. A failed save gives the token back, so the
 * form can be posted again. A post without a token (a page opened before this guard) saves as before.
 */
class FormOnce
{
    public const FIELD = '_once';

    /** How long a claimed token is remembered. */
    protected const TTL = 6 * 3600;

    /** How long a repeat waits for the first request to finish, in milliseconds (tests shorten it). */
    public static int $waitMs = 20000;

    protected const POLL_MS = 250;

    /** Keys this request claimed and has not finished yet. */
    protected static array $claimed = [];

    /** The hidden token field; one per rendered form. */
    public static function field(): HtmlString
    {
        return new HtmlString('<input type="hidden" name="'.self::FIELD.'" value="'.Str::uuid().'">');
    }

    /**
     * Claim the form's token before saving: null when this request is the first (go on and save),
     * otherwise the response for a repeat. $form names the page, $list is where a repeat goes when the
     * first request is still running after the wait.
     */
    public static function repeat(Request $request, string $form, string $list): ?RedirectResponse
    {
        $key = self::key($request, $form);
        if ($key === null) {
            return null;
        }

        $deadline = microtime(true) + self::$waitMs / 1000;
        while (true) {
            if (Cache::add($key, ['state' => 'pending'], self::TTL)) {
                self::$claimed[$key] = true;
                // an exception the page does not catch still gives the token back
                app()->terminating(fn () => self::release());

                return null;
            }

            $first = Cache::get($key);
            if (is_array($first) && ($first['state'] ?? null) === 'done') {
                return swal_redirect(
                    'Already saved',
                    ($first['label'] ?? 'This document').' is saved. Save was clicked more than once, but it was saved only once.',
                    'info',
                    $first['url'],
                );
            }

            if (microtime(true) >= $deadline) {
                return swal_redirect(
                    'Still saving',
                    'This form is still being saved from the first click. Check the list before entering it again.',
                    'warning',
                    $list,
                );
            }

            usleep(self::POLL_MS * 1000);
        }
    }

    /** The save went through: a repeat of this form is sent to $url and told "$label is saved". */
    public static function done(string $label, string $url): void
    {
        foreach (array_keys(self::$claimed) as $key) {
            Cache::put($key, ['state' => 'done', 'label' => $label, 'url' => $url], self::TTL);
        }
        self::$claimed = [];
    }

    /** The save failed: give the token back so the same form can be posted again. */
    public static function release(): void
    {
        foreach (array_keys(self::$claimed) as $key) {
            Cache::forget($key);
        }
        self::$claimed = [];
    }

    protected static function key(Request $request, string $form): ?string
    {
        $token = $request->input(self::FIELD);
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null;
        }

        return self::cacheKey($form, Legacy::userId(), $token);
    }

    /** The cache key of one user's token on one page. */
    public static function cacheKey(string $form, int $userId, string $token): string
    {
        return 'form-once:'.$form.':'.$userId.':'.$token;
    }
}
