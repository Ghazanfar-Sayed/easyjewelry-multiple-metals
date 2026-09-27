<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Port of index.php (login), lockscr.php (lock screen) and signout.php.
 *
 * Behaviour kept from the legacy app:
 *  - e-mail is lower-cased before lookup, password verified with bcrypt;
 *  - "Remember Me" sets a permanent member_id cookie; while that cookie
 *    exists the login page becomes the lock screen (password only) unless
 *    /?diff=1 is requested;
 *  - after login users are sent to a page chosen by role
 *    (1 admin -> dailyreport, 2 salesman -> createinvoice?branch=N, 3 -> shopifyactive).
 */
class LoginController extends Controller
{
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

        if (! Auth::attempt(['useremail' => $email, 'password' => $request->input('member_password')], $remember)) {
            return back()->withInput($request->only('member_email'))
                ->with('swal', ['title' => 'Login Failed', 'text' => 'Please check your Email and Password !', 'icon' => 'error']);
        }

        $request->session()->regenerate();

        $response = Legacy::homeRedirect();

        if ($remember) {
            $minutes = max(60, (int) cfg('cookie_lifetime', 24) * 60);
            $response->withCookie(Cookie::forever('member_id', (string) Auth::id()))
                ->withCookie(cookie('member_login', $email, $minutes));
        } else {
            $response->withCookie(Cookie::forget('member_id'))
                ->withCookie(Cookie::forget('member_login'));
        }

        return $response;
    }

    public function showLockScreen(Request $request)
    {
        if (! $request->cookie('member_id')) {
            return redirect('/');
        }

        if (Auth::check()) {
            return Legacy::homeRedirect();
        }

        $user = DB::table('tbl_user')->where('userid', (int) $request->cookie('member_id'))->first();
        if (! $user) {
            return redirect('/?diff=1')->withCookie(Cookie::forget('member_id'));
        }

        return view('auth.lockscreen', ['lockuser' => $user]);
    }

    public function unlock(Request $request)
    {
        $request->validate(['member_password' => 'required|string']);

        $user = DB::table('tbl_user')->where('userid', (int) $request->cookie('member_id'))->first();

        if (! $user || ! Hash::check($request->input('member_password'), $user->password)) {
            return back()->with('swal', ['title' => 'Login Failed', 'text' => 'Please check your Password !', 'icon' => 'error']);
        }

        Auth::loginUsingId($user->userid, true);
        $request->session()->regenerate();

        $minutes = max(60, (int) cfg('cookie_lifetime', 24) * 60);

        return Legacy::homeRedirect()
            ->withCookie(Cookie::forever('member_id', (string) $user->userid))
            ->withCookie(cookie('member_login', $user->useremail, $minutes));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Like signout.php: member_id survives so the lock screen appears next time.
        return redirect('/')->withCookie(Cookie::forget('member_login'));
    }
}
