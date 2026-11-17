<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ChangeLog;
use App\Support\Legacy;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;

/**
 * Port of index.php (login), lockscr.php (lock screen) and signout.php.
 *
 * Behaviour kept from the legacy app:
 *  - e-mail is lower-cased before lookup, password verified with bcrypt;
 *  - "Remember Me" sets a member_id cookie (30 days, was permanent — FTA plan F18); while that cookie
 *    exists the login page becomes the lock screen (password only) unless
 *    /?diff=1 is requested;
 *  - after login users are sent to the home dashboard (/home, Legacy::homeRedirect(); the legacy
 *    landing pages by role — dailyreport, createinvoice, shopifyactive — stay in the menu).
 *
 * Port-era: when the user has two-factor authentication on (App\Support\TwoFactor) and the
 * browser is not remembered, the right password (login or lock screen) leads to the code page
 * (TwoFactorController) instead of signing in; finishLogin() runs once the code is right.
 */
class LoginController extends Controller
{
    /** Session key of a sign-in waiting for its code: [user, remember, via, expires]. */
    public const PENDING = 'twofactor.pending';

    /** Minutes the code page waits before the password has to be entered again. */
    private const PENDING_MINUTES = 5;

    /** FTA plan F18: days the lock screen remembers the user (was: forever). */
    public const MEMBER_DAYS = 30;

    public function showLoginForm(Request $request)
    {
        if (Auth::check()) {
            return Legacy::homeRedirect();
        }

        if ($request->cookie('member_id') && (int) $request->query('diff') !== 1) {
            return redirect('/lockscr');
        }

        return view('auth.login', [
            'member_login' => $request->cookie('member_login', ''),
        ]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'member_email' => 'required|string',
            'member_password' => 'required|string',
        ]);

        $email = strtolower(trim($request->input('member_email')));
        $remember = $request->boolean('remember');
        $credentials = ['useremail' => $email, 'password' => $request->input('member_password')];

        // FTA plan F18: too many wrong passwords for this e-mail from this address pause it
        if (($wait = PasswordPolicy::lockedFor($email)) > 0) {
            return $this->tooManyAttempts($request, $wait);
        }

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            ChangeLog::login('Failed login', $user instanceof User ? (int) $user->userid : null, $email); // FTA plan F17
            PasswordPolicy::failed($email);

            return back()->withInput($request->only('member_email'))
                ->with('swal', ['title' => 'Login Failed', 'text' => 'Please check your Email and Password !', 'icon' => 'error']);
        }

        PasswordPolicy::succeeded($email);

        if (TwoFactor::needsChallenge($user, $request)) {
            return $this->startChallenge($request, $user, $remember, 'login');
        }

        return $this->finishLogin($request, $user, $remember);
    }

    public function showLockScreen(Request $request)
    {
        if (! $request->cookie('member_id')) {
            return redirect('/');
        }

        if (Auth::check()) {
            return Legacy::homeRedirect();
        }

        $user = User::query()->find((int) $request->cookie('member_id'));
        if (! $user) {
            return redirect('/?diff=1')->withCookie(Cookie::forget('member_id'));
        }

        return view('auth.lockscreen', ['lockuser' => $user]);
    }

    public function unlock(Request $request)
    {
        $request->validate(['member_password' => 'required|string']);

        $user = User::query()->find((int) $request->cookie('member_id'));
        $who = (string) ($user->useremail ?? 'lock screen');
        if (($wait = PasswordPolicy::lockedFor($who)) > 0) {
            return $this->tooManyAttempts($request, $wait);
        }

        if (! $user || ! Hash::check($request->input('member_password'), $user->password)) {
            ChangeLog::login('Failed login', $user ? (int) $user->userid : null, $who); // FTA plan F17
            PasswordPolicy::failed($who);

            return back()->with('swal', ['title' => 'Login Failed', 'text' => 'Please check your Password !', 'icon' => 'error']);
        }

        PasswordPolicy::succeeded($who);

        if (TwoFactor::needsChallenge($user, $request)) {
            return $this->startChallenge($request, $user, true, 'lockscr');
        }

        // The lock screen always signed in with "Remember Me".
        return $this->finishLogin($request, $user, true);
    }

    /** FTA plan F18: the sign-in is paused for this e-mail and address. */
    private function tooManyAttempts(Request $request, int $seconds)
    {
        ChangeLog::login('Failed login', null, strtolower(trim((string) $request->input('member_email', 'lock screen'))).' (paused)');

        return back()->withInput($request->only('member_email'))
            ->with('swal', ['title' => 'Login Failed', 'text' => 'Too many wrong passwords. Try again in '.$seconds.' seconds.', 'icon' => 'error']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Like signout.php: member_id survives so the lock screen appears next time.
        return redirect('/')->withCookie(Cookie::forget('member_login'));
    }

    /**
     * Signs the user in and sends them to their landing page with the legacy cookies:
     * member_id (lock screen) + member_login (pre-filled e-mail) with "Remember Me", none without.
     */
    public function finishLogin(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $response = Legacy::homeRedirect();

        if ($remember) {
            $minutes = max(60, (int) cfg('cookie_lifetime', 24) * 60);
            $response->withCookie(cookie('member_id', (string) $user->userid, self::MEMBER_DAYS * 24 * 60))
                ->withCookie(cookie('member_login', (string) $user->useremail, $minutes));
        } else {
            $response->withCookie(Cookie::forget('member_id'))
                ->withCookie(Cookie::forget('member_login'));
        }

        return $response;
    }

    private function startChallenge(Request $request, User $user, bool $remember, string $via)
    {
        $request->session()->put(self::PENDING, [
            'user' => (int) $user->getKey(),
            'remember' => $remember,
            'via' => $via,
            'expires' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);

        return redirect('/twofactor');
    }
}
