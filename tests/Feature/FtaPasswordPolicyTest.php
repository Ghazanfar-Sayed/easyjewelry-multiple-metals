<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\GeneralSettings;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\PasswordPolicy;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F18: the password policy (App\Support\PasswordPolicy) — length, complexity, history, a
 * password an admin gave changed at the next sign-in, expiry, the sign-in pause, and the lock-screen
 * cookie that no longer lives forever.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaPasswordPolicyTest.php
 */
class FtaPasswordPolicyTest extends TestCase
{
    use InsertsLegacyRows;

    private const START = 'Start-pass-1!';

    private User $admin;

    private int $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['password_min_length' => 8, 'password_complexity' => 1, 'password_history' => 5,
            'password_expiry_days' => 0, 'password_change_first' => 1, 'login_max_attempts' => 5]);
        app(SiteConfig::class)->refresh();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->clerk = (int) DB::table('tbl_user')->insertGetId(PasswordPolicy::columns(self::START, false) + [
            'username' => 'policyclerk', 'useremail' => 'policyclerk@example.test', 'branch' => 1, 'role' => 2,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now(),
        ]);
        RateLimiter::clear(PasswordPolicy::throttleKey('policyclerk@example.test'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function clerk(): object
    {
        return DB::table('tbl_user')->where('userid', $this->clerk)->first();
    }

    public function test_the_rules(): void
    {
        $clerk = $this->clerk();
        $this->assertNotSame([], PasswordPolicy::errors('Ab1!', $clerk), 'too short');
        $this->assertNotSame([], PasswordPolicy::errors('abcdefgh12', $clerk), 'no upper case, no symbol');
        $this->assertNotSame([], PasswordPolicy::errors('Policyclerk', (object) ['username' => 'policyclerk']), 'the user name');
        $this->assertNotSame([], PasswordPolicy::errors(self::START, $clerk), 'the current password');
        $this->assertSame([], PasswordPolicy::errors('Brand-New-9#', $clerk));

        // the history: the last 5 are refused, the 6th back may be used again
        $passwords = ['Second-pass-2!', 'Third-pass-3!', 'Fourth-pass-4!', 'Fifth-pass-5!', 'Sixth-pass-6!', 'Seventh-pass-7!'];
        foreach ($passwords as $p) {
            PasswordPolicy::set($this->clerk, $p, false);
        }
        $this->assertNotSame([], PasswordPolicy::errors('Third-pass-3!', $this->clerk()), 'one of the last 5');
        $this->assertSame([], PasswordPolicy::errors(self::START, $this->clerk()), 'older than the last 5');
        $this->assertSame(5, DB::table('tbl_password_history')->where('user_id', $this->clerk)->count());

        DB::table('tbl_config')->where('id', 1)->update(['password_complexity' => 0, 'password_min_length' => 6]);
        app(SiteConfig::class)->refresh();
        $this->assertSame([], PasswordPolicy::errors('simple', $this->clerk()), 'the rules follow the settings');

        $generated = PasswordPolicy::generate();
        $this->assertTrue(PasswordPolicy::isComplex($generated) && strlen($generated) >= 12);
    }

    public function test_a_password_an_admin_gave_is_changed_at_the_next_sign_in(): void
    {
        // the admin resets the clerk's password (classic): a weak one is refused, a good one is to be changed
        $this->actingAs($this->admin)->post('/modals/modalgeneratepassword', ['useridforpassword' => $this->clerk, 'password' => 'weak'])->assertRedirect();
        $this->assertTrue(Hash::check(self::START, $this->clerk()->password));
        $this->actingAs($this->admin)->post('/modals/modalgeneratepassword', ['useridforpassword' => $this->clerk, 'password' => 'Given-By-Admin-1!'])->assertRedirect();
        $this->assertSame(1, (int) $this->clerk()->must_change_password);

        // nothing opens before the change
        $clerk = User::find($this->clerk);
        $this->actingAs($clerk)->get('/dailyreport')->assertRedirect('/changepassword');
        $this->actingAs($clerk)->get('/changepassword')->assertOk()->assertSee('Your password was given by an administrator');

        // the same password is refused, a new one opens the app
        $this->actingAs($clerk)->post('/modals/modalchangepassword', ['txtoldpass' => 'Given-By-Admin-1!', 'txtnewpass' => 'Given-By-Admin-1!', 'txtconfpass' => 'Given-By-Admin-1!', 'forced' => 1]);
        $this->assertSame(1, (int) $this->clerk()->must_change_password);
        $this->actingAs($clerk)->post('/modals/modalchangepassword', ['txtoldpass' => 'Given-By-Admin-1!', 'txtnewpass' => 'My-Own-Pass-2#', 'txtconfpass' => 'My-Own-Pass-2#', 'forced' => 1])->assertRedirect();
        $this->assertSame(0, (int) $this->clerk()->must_change_password);
        $this->assertTrue(Hash::check('My-Own-Pass-2#', $this->clerk()->password));
        $this->actingAs(User::find($this->clerk))->get('/changepassword')->assertRedirect();
    }

    public function test_an_expired_password_and_a_new_user(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['password_expiry_days' => 30]);
        app(SiteConfig::class)->refresh();
        DB::table('tbl_user')->where('userid', $this->clerk)->update(['password_changed_at' => now()->subDays(40)]);
        $this->actingAs(User::find($this->clerk))->get('/dailyreport')->assertRedirect('/changepassword');
        $this->actingAs(User::find($this->clerk))->get('/changepassword')->assertSee('older than 30 days');

        // a user an admin adds (classic) changes the password at the first sign-in
        $this->actingAs($this->admin)->post('/modals/modaladduser', ['usernameadduser' => 'policynew', 'useremailadduser' => 'PolicyNew@example.test',
            'passwordadduser' => 'Admin-Gave-3$', 'branchadduser' => 1, 'roleadduser' => 2])->assertRedirect();
        $new = DB::table('tbl_user')->where('useremail', 'policynew@example.test')->first();
        $this->assertSame([1, true], [(int) $new->must_change_password, $new->password_changed_at !== null]);
        $this->actingAs($this->admin)->post('/modals/modaladduser', ['usernameadduser' => 'policyweak', 'useremailadduser' => 'policyweak@example.test',
            'passwordadduser' => 'weakpass', 'branchadduser' => 1, 'roleadduser' => 2]);
        $this->assertFalse(DB::table('tbl_user')->where('useremail', 'policyweak@example.test')->exists());
    }

    public function test_the_sign_in_pauses_after_too_many_wrong_passwords(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['member_email' => 'policyclerk@example.test', 'member_password' => 'wrong-'.$i]);
        }
        $this->post('/login', ['member_email' => 'policyclerk@example.test', 'member_password' => self::START])
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Too many wrong passwords'));
        $this->assertGuest();

        RateLimiter::clear(PasswordPolicy::throttleKey('policyclerk@example.test'));
        $response = $this->post('/login', ['member_email' => 'policyclerk@example.test', 'member_password' => self::START, 'remember' => 1]);
        $this->assertAuthenticated();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'member_id');
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(time() + 30 * 86400, $cookie->getExpiresTime(), 120, 'the lock screen remembers the user for 30 days, not forever');
    }

    public function test_both_settings_pages_show_the_policy(): void
    {
        $this->actingAs($this->admin)->get('/generalset')->assertOk()->assertSee('Passwords')->assertSee('name="password_history"', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertSee('Passwords')->assertFormSet(['password_min_length' => 8, 'password_history' => 5, 'password_complexity' => 1]);

        $this->assertSame(['password_min_length' => 64, 'password_complexity' => 0, 'login_max_attempts' => 3],
            PasswordPolicy::fromInput(['password_min_length' => 500, 'password_complexity' => '0', 'login_max_attempts' => 1]), 'clamped to the ranges');
    }

    public function test_the_panel_profile_follows_the_policy(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $clerk = User::find($this->clerk);

        Livewire::actingAs($clerk)->test(EditProfile::class)
            ->fillForm(['currentPassword' => self::START, 'password' => 'weakpass1', 'passwordConfirmation' => 'weakpass1'])
            ->call('save')
            ->assertHasFormErrors(['password']);
        $this->assertTrue(Hash::check(self::START, $this->clerk()->password));

        Livewire::actingAs($clerk)->test(EditProfile::class)
            ->fillForm(['currentPassword' => self::START, 'password' => 'Panel-Pass-8%', 'passwordConfirmation' => 'Panel-Pass-8%'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('Panel-Pass-8%', $this->clerk()->password));
        $this->assertSame(1, DB::table('tbl_password_history')->where('user_id', $this->clerk)->count());
    }
}
