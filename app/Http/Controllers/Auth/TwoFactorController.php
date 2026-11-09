<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Http\Request;

/**
 * The Classic second sign-in step (port-era), shown after the right password on the login page or
 * the lock screen when the user has two-factor authentication on (LoginController::PENDING).
 *
 * GET  /twofactor          code page; ?method=app|recovery|email switches method (e-mail sends a code)
 * POST /twofactor          checks the code, then LoginController::finishLogin()
 * POST /twofactor/email    sends a new e-mail code
 * GET  /twofactor/cancel   back to the password
 */
class TwoFactorController extends Controller
{
    public function show(Request $request)
    {
        if (! $user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        $methods = TwoFactor::methods($user);
        $method = $this->method($request, $methods);

        // Choosing "Code by e-mail" mails the first code; "Send a new code" mails another.
        if ($method === 'email' && ! $request->session()->get(LoginController::PENDING.'.email_sent')) {
            TwoFactor::sendEmailCode($user);
            $request->session()->put(LoginController::PENDING.'.email_sent', true);
        }

        return view('auth.twofactor', [
            'twofactoruser' => $user,
            'methods' => $methods,
            'method' => $method,
            'trustedDays' => max(1, (int) config('legacy.two_factor.trusted_days', 30)),
        ]);
    }

    public function verify(Request $request)
    {
        if (! $user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        $request->validate(['code' => 'required|string|max:64']);

        $method = $this->method($request, TwoFactor::methods($user));
        $back = redirect('/twofactor?method='.$method);

        if (TwoFactor::isRateLimited($user)) {
            return $back->with('swal', [
                'title' => 'Too many attempts',
                'text' => 'Please wait '.TwoFactor::rateLimitSeconds($user).' seconds and try again.',
                'icon' => 'error',
            ]);
        }

        if (! TwoFactor::verify($user, $method, (string) $request->input('code'))) {
            return $back->with('swal', [
                'title' => 'Wrong code',
                'text' => $method === 'email'
                    ? 'The code is wrong or has expired. Send a new code if needed.'
                    : 'Please check the code and try again.',
                'icon' => 'error',
            ]);
        }

        $remember = (bool) $request->session()->get(LoginController::PENDING.'.remember');
        $request->session()->forget(LoginController::PENDING);

        if ($request->boolean('trust_device')) {
            TwoFactor::trustDevice($user, $request);
        }

        return app(LoginController::class)->finishLogin($request, $user, $remember);
    }

    public function sendEmail(Request $request)
    {
        if (! $user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        $sent = TwoFactor::sendEmailCode($user);
        $request->session()->put(LoginController::PENDING.'.email_sent', true);

        return redirect('/twofactor?method=email')->with('swal', $sent
            ? ['title' => 'Code sent', 'text' => 'A new code was sent to '.$user->useremail.'.', 'icon' => 'success']
            : ['title' => 'Please wait', 'text' => 'A code was sent a moment ago. Try again in a minute.', 'icon' => 'warning']);
    }

    public function cancel(Request $request)
    {
        $via = $request->session()->get(LoginController::PENDING.'.via');
        $request->session()->forget(LoginController::PENDING);

        return redirect($via === 'lockscr' ? '/lockscr' : '/');
    }

    /** The user who entered the right password less than 5 minutes ago, if any. */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(LoginController::PENDING);

        if (! is_array($pending) || (int) ($pending['expires'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find((int) ($pending['user'] ?? 0));

        // Switched off (or reset by an admin) since the password was entered: nothing to ask.
        return $user && TwoFactor::methods($user) !== [] ? $user : null;
    }

    /** @param  array<string, string>  $methods */
    private function method(Request $request, array $methods): string
    {
        $method = (string) $request->input('method', '');

        return array_key_exists($method, $methods) ? $method : (string) array_key_first($methods);
    }

    private function expired(Request $request)
    {
        $request->session()->forget(LoginController::PENDING);

        return redirect('/')->with('swal', ['title' => 'Please sign in again', 'text' => 'The sign-in has expired.', 'icon' => 'warning']);
    }
}
