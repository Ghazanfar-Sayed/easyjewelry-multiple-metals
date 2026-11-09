<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\Auth\LoginController;
use App\Models\Role;
use App\Models\User;
use App\Support\TwoFactor;
use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Two-factor authentication (App\Support\TwoFactor): the Classic login / lock screen + /twofactor,
 * the forced setup for admins (EnsureTwoFactorSetUp), "Remember this device", the reset, and the
 * Filament panel login. The cache is an in-memory store so used codes and attempt counters never
 * reach the dev site.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TwoFactorTest.php
 */
class TwoFactorTest extends TestCase
{
    private const PASSWORD = 'secret-2fa';

    private User $admin;

    private User $salesman;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'legacy.two_factor.enabled' => true,
            'legacy.two_factor.required_roles' => [Role::ADMIN],
            'legacy.two_factor.trusted_days' => 30,
        ]);
        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->admin = $this->makeUser('TFA Admin', 'tfa.admin@example.com', Role::ADMIN);
        $salesRole = (int) DB::table('tbl_role')->where('id', '!=', Role::ADMIN)->orderBy('id')->value('id');
        $this->salesman = $this->makeUser('TFA Sales', 'tfa.sales@example.com', $salesRole ?: 2);

        $this->secret = TwoFactor::app()->generateSecret();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function makeUser(string $name, string $email, int $role): User
    {
        return User::create([
            'username' => $name, 'useremail' => $email, 'password' => Hash::make(self::PASSWORD), 'role' => $role,
            'branch' => 0, 'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '',
            'color' => '', 'dppicid' => 0,
        ]);
    }

    private function enableApp(User $user): array
    {
        $codes = ['AAAA-1111', 'BBBB-2222'];
        $user->saveAppAuthenticationSecret($this->secret);
        $user->saveAppAuthenticationRecoveryCodes(array_map(fn ($c) => Hash::make($c), $codes));

        return $codes;
    }

    private function currentCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp($this->secret);
    }

    private function postLogin(User $user, bool $remember = false)
    {
        return $this->post('/login', ['member_email' => $user->useremail, 'member_password' => self::PASSWORD, 'remember' => $remember ? 1 : null]);
    }

    // ---- Classic login ----

    public function test_without_two_factor_the_password_signs_in_as_before(): void
    {
        $this->postLogin($this->salesman, remember: true)
            ->assertRedirect()
            ->assertCookie('member_id', (string) $this->salesman->userid);

        $this->assertAuthenticatedAs($this->salesman);
    }

    public function test_wrong_password_never_reaches_the_code_page(): void
    {
        $this->enableApp($this->salesman);

        $this->post('/login', ['member_email' => $this->salesman->useremail, 'member_password' => 'wrong'])
            ->assertSessionHas('swal');

        $this->assertGuest();
        $this->assertNull(session(LoginController::PENDING));
    }

    public function test_app_code_is_asked_after_the_password_and_works_once(): void
    {
        $this->enableApp($this->salesman);

        $this->postLogin($this->salesman, remember: true)->assertRedirect('/twofactor');
        $this->assertGuest();
        $this->get('/twofactor')->assertOk()->assertSee('Two-factor verification')->assertSee('Recovery code');

        $this->post('/twofactor', ['method' => 'app', 'code' => '000000'])->assertRedirect('/twofactor?method=app');
        $this->assertGuest();

        $code = $this->currentCode();
        $this->post('/twofactor', ['method' => 'app', 'code' => $code])
            ->assertRedirect()
            ->assertCookie('member_id', (string) $this->salesman->userid);
        $this->assertAuthenticatedAs($this->salesman);

        // The same code cannot open a second session.
        Auth::logout();
        $this->postLogin($this->salesman)->assertRedirect('/twofactor');
        $this->post('/twofactor', ['method' => 'app', 'code' => $code]);
        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        [$recovery] = $this->enableApp($this->salesman);

        $this->postLogin($this->salesman);
        $this->post('/twofactor', ['method' => 'recovery', 'code' => $recovery])->assertRedirect();
        $this->assertAuthenticatedAs($this->salesman);
        $this->assertCount(1, $this->salesman->fresh()->getAppAuthenticationRecoveryCodes());

        Auth::logout();
        $this->postLogin($this->salesman);
        $this->post('/twofactor', ['method' => 'recovery', 'code' => $recovery]);
        $this->assertGuest();
    }

    public function test_email_code_goes_to_useremail_and_signs_in(): void
    {
        Notification::fake();
        $this->salesman->toggleEmailAuthentication(true);

        $this->postLogin($this->salesman)->assertRedirect('/twofactor');
        $this->get('/twofactor')->assertOk()->assertSee('tfa.sales@example.com');

        $sent = null;
        Notification::assertSentTo($this->salesman, VerifyEmailAuthentication::class, function ($n, $channels, $notifiable) use (&$sent) {
            $sent = $n->code;

            return $notifiable->routeNotificationFor('mail') === 'tfa.sales@example.com';
        });

        $this->post('/twofactor', ['method' => 'email', 'code' => $sent])->assertRedirect();
        $this->assertAuthenticatedAs($this->salesman);
    }

    public function test_expired_email_code_is_refused(): void
    {
        Notification::fake();
        $this->salesman->toggleEmailAuthentication(true);
        $this->postLogin($this->salesman);
        $this->get('/twofactor');

        $sent = null;
        Notification::assertSentTo($this->salesman, VerifyEmailAuthentication::class, function ($n) use (&$sent) {
            $sent = $n->code;

            return true;
        });

        // The code lives 4 minutes, the sign-in 5: after 4½ the code is refused on the code page...
        $this->travel(270)->seconds();
        $this->post('/twofactor', ['method' => 'email', 'code' => $sent])
            ->assertRedirect('/twofactor?method=email')
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Wrong code');
        $this->assertGuest();

        // ...and after 5 the sign-in itself has expired: back to the password.
        $this->travel(60)->seconds();
        $this->get('/twofactor')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_remembered_device_skips_the_code_and_a_password_change_forgets_it(): void
    {
        $this->enableApp($this->salesman);

        $this->postLogin($this->salesman);
        $response = $this->post('/twofactor', ['method' => 'app', 'code' => $this->currentCode(), 'trust_device' => 1]);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::COOKIE);
        $this->assertNotNull($cookie, 'ej_device cookie queued');
        $this->assertSame(1, DB::table('tbl_user_trusted_device')->where('user_id', $this->salesman->userid)->count());

        $token = decrypt($cookie->getValue(), false);
        $token = str_contains($token, '|') ? explode('|', $token, 2)[1] : $token;

        Auth::logout();
        $this->withCookie(TwoFactor::COOKIE, $token);
        $this->postLogin($this->salesman)->assertRedirect();
        $this->assertAuthenticatedAs($this->salesman);

        // Another user's cookie is no good.
        Auth::logout();
        $this->enableApp($this->admin);
        $this->postLogin($this->admin)->assertRedirect('/twofactor');

        // Expired.
        DB::table('tbl_user_trusted_device')->update(['expires_at' => now()->subMinute()]);
        $this->postLogin($this->salesman)->assertRedirect('/twofactor');

        TwoFactor::forgetDevices($this->salesman);
        $this->assertSame(0, DB::table('tbl_user_trusted_device')->where('user_id', $this->salesman->userid)->count());
    }

    public function test_lock_screen_unlock_is_challenged_too(): void
    {
        $this->enableApp($this->salesman);

        $this->withCookie('member_id', (string) $this->salesman->userid)
            ->post('/lockscr', ['member_password' => self::PASSWORD])
            ->assertRedirect('/twofactor');
        $this->assertGuest();

        $this->get('/twofactor/cancel')->assertRedirect('/lockscr');
    }

    public function test_five_wrong_codes_lock_the_challenge(): void
    {
        $this->enableApp($this->salesman);
        $this->postLogin($this->salesman);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/twofactor', ['method' => 'app', 'code' => '000000']);
        }

        $this->post('/twofactor', ['method' => 'app', 'code' => $this->currentCode()])
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Too many attempts');
        $this->assertGuest();
    }

    // ---- Forced setup and reset ----

    public function test_admin_without_two_factor_is_sent_to_setup_but_a_salesman_is_not(): void
    {
        $setup = Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl();

        $this->actingAs($this->admin)->get('/viewusers')->assertRedirect($setup);
        $this->actingAs($this->admin)->get('/admin/daily-report')->assertRedirect($setup);
        $this->actingAs($this->admin)->get($setup)->assertOk();

        $this->actingAs($this->salesman)->get('/viewusers')->assertDontSee($setup);
        $this->assertFalse($this->actingAs($this->salesman)->get('/admin/daily-report')->isRedirect($setup));

        $this->enableApp($this->admin);
        $this->actingAs($this->admin->fresh())->get('/viewusers')->assertOk();

        config(['legacy.two_factor.enabled' => false]);
        TwoFactor::reset($this->admin);
        $this->actingAs($this->admin->fresh())->get('/viewusers')->assertOk();
    }

    public function test_reset_switches_everything_off(): void
    {
        $this->enableApp($this->admin);
        $this->admin->toggleEmailAuthentication(true);
        $oldToken = Str::random(60);
        $this->admin->forceFill(['remember_token' => $oldToken])->save();
        DB::table('tbl_user_trusted_device')->insert([
            'user_id' => $this->admin->userid, 'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(), 'created_at' => now(),
        ]);

        $this->artisan('ej:2fa-reset', ['email' => 'TFA.Admin@example.com'])->assertSuccessful();

        $fresh = $this->admin->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->getAppAuthenticationRecoveryCodes());
        $this->assertNotSame($oldToken, $fresh->remember_token);
        $this->assertSame(0, DB::table('tbl_user_trusted_device')->where('user_id', $this->admin->userid)->count());
    }

    public function test_secret_is_stored_encrypted(): void
    {
        $this->enableApp($this->salesman);

        $raw = DB::table('tbl_user')->where('userid', $this->salesman->userid)->value('app_authentication_secret');
        $this->assertNotSame($this->secret, $raw);
        $this->assertSame($this->secret, $this->salesman->fresh()->getAppAuthenticationSecret());
        $this->assertArrayNotHasKey('app_authentication_secret', $this->salesman->fresh()->toArray());
    }

    // ---- Filament panel login ----

    public function test_panel_login_asks_for_the_code_then_signs_in(): void
    {
        $this->enableApp($this->salesman);

        $component = Livewire::test(Login::class)
            ->fillForm(['email' => 'TFA.Sales@example.com', 'password' => self::PASSWORD])
            ->call('authenticate')
            ->assertNotSet('userUndertakingMultiFactorAuthentication', null);
        $this->assertGuest();

        $component->set('data.multiFactor.app.code', $this->currentCode())
            ->set('data.multiFactor.trustDevice', true)
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($this->salesman);
        $this->assertSame(1, DB::table('tbl_user_trusted_device')->where('user_id', $this->salesman->userid)->count());
    }

    public function test_panel_login_skips_the_code_on_a_remembered_device(): void
    {
        $this->enableApp($this->salesman);
        $token = Str::random(40);
        DB::table('tbl_user_trusted_device')->insert([
            'user_id' => $this->salesman->userid, 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(3), 'created_at' => now(),
        ]);

        Livewire::withCookie(TwoFactor::COOKIE, $token)
            ->test(Login::class)
            ->fillForm(['email' => 'tfa.sales@example.com', 'password' => self::PASSWORD])
            ->call('authenticate')
            ->assertSet('userUndertakingMultiFactorAuthentication', null);

        $this->assertAuthenticatedAs($this->salesman);
    }
}
