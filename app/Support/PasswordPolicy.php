<?php

namespace App\Support;

use App\Services\SiteConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * The password policy (FTA plan F18; the FTA's "password controls"; QuickBooks: complex passwords that
 * expire, no reuse). Settings > General, both UIs:
 *
 *  - minimum length (default 8) and complexity (a lower-case and an upper-case letter, a digit and a
 *    symbol; on by default); never the user's name or e-mail
 *  - history: the last N passwords (default 5) are never used again (tbl_password_history)
 *  - first sign-in: a password an administrator gave (new user, reset) must be changed at the next
 *    sign-in (on by default)
 *  - expiry: after N days (0 = never, the default) the password must be changed
 *  - sign-in attempts: N wrong passwords a minute for one e-mail and address lock it for a minute
 *
 * Every place that sets a password goes through set() (classic modals, the panel's user form, reset and
 * profile), and App\Http\Middleware\EnsurePasswordCurrent sends a user who must change it to /changepassword.
 */
class PasswordPolicy
{
    /** setting => [label, default, min, max] */
    public const SETTINGS = [
        'password_min_length' => ['Minimum length', 8, 6, 64],
        'password_complexity' => ['Upper and lower case, a digit and a symbol', 1, 0, 1],
        'password_history' => ['Passwords that may not be used again', 5, 0, 24],
        'password_expiry_days' => ['Expires after (days, 0 = never)', 0, 0, 365],
        'password_change_first' => ['A password an admin gave is changed at the next sign-in', 1, 0, 1],
        'login_max_attempts' => ['Wrong sign-ins a minute before a pause', 5, 3, 20],
    ];

    public const SYMBOLS = '![]{}()%&*$#^<>~@|';

    public static function setting(string $name): int
    {
        [, $default, $min, $max] = self::SETTINGS[$name];
        $value = app(SiteConfig::class)->row()->{$name} ?? null;

        return $value === null || $value === '' ? $default : max($min, min($max, (int) $value));
    }

    /** The rules in one sentence (helper text of the password fields). */
    public static function describe(): string
    {
        $text = 'At least '.self::setting('password_min_length').' characters';
        if (self::setting('password_complexity')) {
            $text .= ' with an upper-case and a lower-case letter, a digit and a symbol';
        }
        if (($history = self::setting('password_history')) > 0) {
            $text .= '; not one of your last '.$history;
        }

        return $text.'.';
    }

    /**
     * Why this password may not be used, [] when it may.
     *
     * @return list<string>
     */
    public static function errors(#[SensitiveParameter] string $password, ?object $user = null): array
    {
        $errors = [];
        $min = self::setting('password_min_length');
        if (mb_strlen($password) < $min) {
            $errors[] = 'The password must have at least '.$min.' characters.';
        }
        if (self::setting('password_complexity') && ! self::isComplex($password)) {
            $errors[] = 'The password must have an upper-case and a lower-case letter, a digit and a symbol.';
        }
        if ($user !== null) {
            $lower = mb_strtolower($password);
            foreach (['username', 'useremail'] as $field) {
                $value = mb_strtolower(trim((string) ($user->{$field} ?? '')));
                if ($value !== '' && ($lower === $value || ($field === 'useremail' && $lower === strtok($value, '@')))) {
                    $errors[] = 'The password may not be the user name or e-mail.';
                    break;
                }
            }
            if (isset($user->userid) && self::wasUsed((int) $user->userid, $password)) {
                $errors[] = 'This password was used before: choose one you have not used in your last '.max(1, self::setting('password_history')).' passwords.';
            }
        }

        return $errors;
    }

    public static function isComplex(#[SensitiveParameter] string $password): bool
    {
        return preg_match('/\p{Ll}/u', $password) && preg_match('/\p{Lu}/u', $password)
            && preg_match('/\d/', $password) && preg_match('/[^\p{L}\d]/u', $password);
    }

    /** Is it the current password or one of the last N? */
    public static function wasUsed(int $userId, #[SensitiveParameter] string $password): bool
    {
        $current = (string) DB::table('tbl_user')->where('userid', $userId)->value('password');
        if ($current !== '' && Hash::check($password, $current)) {
            return true;
        }
        $history = self::setting('password_history');
        if ($history <= 0) {
            return false;
        }
        foreach (DB::table('tbl_password_history')->where('user_id', $userId)->orderByDesc('id')->limit($history)->pluck('password_hash') as $hash) {
            if (Hash::check($password, (string) $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Set a user's password (check errors() first). $byAdmin: an administrator gave it (new user,
     * reset), so it is changed at the next sign-in when the policy says so; otherwise the user chose it.
     * The old password joins the history.
     */
    public static function set(int $userId, #[SensitiveParameter] string $password, bool $byAdmin): void
    {
        $old = (string) DB::table('tbl_user')->where('userid', $userId)->value('password');
        if ($old !== '') {
            DB::table('tbl_password_history')->insert(['user_id' => $userId, 'password_hash' => $old, 'created_at' => now()]);
            $keep = max(1, self::setting('password_history'));
            $stale = DB::table('tbl_password_history')->where('user_id', $userId)->orderByDesc('id')->skip($keep)->take(PHP_INT_MAX)->pluck('id');
            if ($stale->isNotEmpty()) {
                DB::table('tbl_password_history')->whereIn('id', $stale)->delete();
            }
        }

        DB::table('tbl_user')->where('userid', $userId)->update(self::columns($password, $byAdmin));
    }

    /** The tbl_user columns of a new password (a new user is inserted with them). */
    public static function columns(#[SensitiveParameter] string $password, bool $byAdmin): array
    {
        return [
            'password' => Hash::make($password),
            'password_changed_at' => now(),
            'must_change_password' => $byAdmin && self::setting('password_change_first') ? 1 : 0,
        ];
    }

    /** Must this user change the password before going on? (given by an admin, or expired) */
    public static function mustChange(?object $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ((int) ($user->must_change_password ?? 0) === 1) {
            return true;
        }

        return self::isExpired($user);
    }

    public static function isExpired(object $user): bool
    {
        $days = self::setting('password_expiry_days');
        $changed = $user->password_changed_at ?? null;

        return $days > 0 && $changed !== null && strtotime((string) $changed) < strtotime('-'.$days.' days');
    }

    /** Why a password must be changed now (the change page's heading). */
    public static function reason(?object $user): string
    {
        return $user !== null && (int) ($user->must_change_password ?? 0) !== 1 && self::isExpired($user)
            ? 'Your password is older than '.self::setting('password_expiry_days').' days: choose a new one to go on.'
            : 'Your password was given by an administrator: choose your own to go on.';
    }

    /** A password that meets the policy (generate buttons). */
    public static function generate(int $length = 12): string
    {
        $length = max($length, self::setting('password_min_length'));
        $sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', self::SYMBOLS];
        $all = implode('', $sets);
        $chars = array_map(fn (string $set) => $set[random_int(0, strlen($set) - 1)], $sets);
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    // ------------------------------------------------------------------ sign-in throttle

    public static function throttleKey(string $who): string
    {
        return 'login:'.mb_strtolower(trim($who)).'|'.request()->ip();
    }

    /** Seconds until this e-mail may try again from this address, 0 when it may now. */
    public static function lockedFor(string $who): int
    {
        $key = self::throttleKey($who);

        return RateLimiter::tooManyAttempts($key, self::setting('login_max_attempts')) ? max(1, RateLimiter::availableIn($key)) : 0;
    }

    public static function failed(string $who): void
    {
        RateLimiter::hit(self::throttleKey($who), 60);
    }

    public static function succeeded(string $who): void
    {
        RateLimiter::clear(self::throttleKey($who));
    }

    // ------------------------------------------------------------------ settings pages

    /**
     * The settings of a settings form (both UIs), clamped to their ranges.
     *
     * @return array<string, int>
     */
    public static function fromInput(array $input): array
    {
        $out = [];
        foreach (self::SETTINGS as $name => [, $default, $min, $max]) {
            if (! array_key_exists($name, $input)) {
                continue; // a form without the field keeps the stored value
            }
            $value = $input[$name];
            $out[$name] = $max === 1 && $min === 0
                ? (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0)
                : max($min, min($max, (int) $value));
        }

        return $out;
    }
}
