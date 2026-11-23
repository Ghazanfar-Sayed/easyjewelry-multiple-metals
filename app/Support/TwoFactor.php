<?php

namespace App\Support;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Two-factor authentication (port-era) shared by the Classic login / lock screen
 * (App\Http\Controllers\Auth\TwoFactorController) and the Filament panel login.
 *
 * The methods are Filament's own providers registered in AdminPanelProvider —
 * AppAuthentication (authenticator app, single-use recovery codes) and EmailAuthentication
 * (6-digit code, 4 minutes) — so a code, secret or recovery code behaves the same in both UIs,
 * and the attempt limit is Filament's (5 wrong codes per minute per user, one counter for both).
 *
 * "Remember this device": a random token in the ej_device cookie (encrypted by EncryptCookies),
 * its sha256 in tbl_user_trusted_device for config('legacy.two_factor.trusted_days').
 */
final class TwoFactor
{
    public const COOKIE = 'ej_device';

    /** config legacy.two_factor.enabled: false lets everybody in with the password only. */
    public static function enabled(): bool
    {
        return (bool) config('legacy.two_factor.enabled', true);
    }

    public static function app(): ?AppAuthentication
    {
        return self::provider(AppAuthentication::class);
    }

    public static function email(): ?EmailAuthentication
    {
        return self::provider(EmailAuthentication::class);
    }

    /**
     * The methods this user has switched on, in the order the challenge offers them.
     *
     * @return array<string, string> id => label ('app' => 'Authenticator app', ...)
     */
    public static function methods(User $user): array
    {
        $methods = [];

        if (($app = self::app()) && $app->isEnabled($user)) {
            $methods['app'] = 'Authenticator app';
            if ($app->isRecoverable()) {
                $methods['recovery'] = 'Recovery code';
            }
        }

        if (($email = self::email()) && $email->isEnabled($user)) {
            $methods['email'] = 'Code by e-mail';
        }

        return $methods;
    }

    /** After the right password: does this login still need the second step? */
    public static function needsChallenge(User $user, Request $request): bool
    {
        return self::enabled()
            && self::methods($user) !== []
            && ! self::isTrusted($user, $request);
    }

    /** Checks a code for one method; every attempt (right or wrong) counts towards the limit. */
    public static function verify(User $user, string $method, #[SensitiveParameter] string $code): bool
    {
        if (! array_key_exists($method, self::methods($user))) {
            return false;
        }

        self::challenge()->hitRateLimiter($user);

        $code = trim($code);

        return match ($method) {
            'app' => self::app()->verifyCode(preg_replace('/\s+/', '', $code), $user->getAppAuthenticationSecret(), shouldPreventCodeReuse: true),
            'recovery' => self::app()->verifyRecoveryCode($code, $user),
            'email' => self::email()->verifyCode(preg_replace('/\s+/', '', $code), $user),
            default => false,
        };
    }

    public static function isRateLimited(User $user): bool
    {
        return self::challenge()->isRateLimited($user);
    }

    public static function rateLimitSeconds(User $user): int
    {
        return self::challenge()->getRateLimiterAvailableInSeconds($user);
    }

    /** Mails a new code; false when two were already sent in the last minute. */
    public static function sendEmailCode(User $user): bool
    {
        return (bool) self::email()?->sendCode($user);
    }

    // ---- Remember this device ----

    public static function trustDevice(User $user, Request $request): void
    {
        $token = Str::random(40);
        $days = max(1, (int) config('legacy.two_factor.trusted_days', 30));

        DB::table('tbl_user_trusted_device')->where('expires_at', '<=', now())->delete();

        DB::table('tbl_user_trusted_device')->insert([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip' => (string) $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays($days),
            'created_at' => now(),
        ]);

        Cookie::queue(Cookie::make(self::COOKIE, $token, $days * 24 * 60, httpOnly: true));
    }

    public static function isTrusted(User $user, Request $request): bool
    {
        $token = (string) $request->cookie(self::COOKIE, '');
        if ($token === '') {
            return false;
        }

        $id = DB::table('tbl_user_trusted_device')
            ->where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->value('id');

        if (! $id) {
            return false;
        }

        DB::table('tbl_user_trusted_device')->where('id', $id)->update(['last_used_at' => now()]);

        return true;
    }

    /** Every remembered browser of the user asks for the code again. */
    public static function forgetDevices(User|int $user): void
    {
        DB::table('tbl_user_trusted_device')->where('user_id', $user instanceof User ? $user->getKey() : $user)->delete();
    }

    /**
     * Lost phone: switch both methods off and forget the remembered browsers. A new
     * remember_token ends "Remember Me" logins, so the next sign-in starts with the password
     * (and, for a role that must use it, the setup page).
     */
    public static function reset(User $user): void
    {
        $user->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
            'has_email_authentication' => false,
            'remember_token' => Str::random(60),
        ])->save();

        self::forgetDevices($user);
    }

    private static function challenge(): MultiFactorChallenge
    {
        return MultiFactorChallenge::make();
    }

    /**
     * @template T
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private static function provider(string $class): ?object
    {
        foreach (Filament::getPanel('admin')->getMultiFactorAuthenticationProviders() as $provider) {
            if ($provider instanceof $class) {
                return $provider;
            }
        }

        return null;
    }
}
