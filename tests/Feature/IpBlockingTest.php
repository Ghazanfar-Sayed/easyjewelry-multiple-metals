<?php

namespace Tests\Feature;

use App\Filament\Pages\IpBlocking;
use App\Models\IpRule;
use App\Models\Role;
use App\Models\User;
use App\Services\IpBlocking\IpBlocker;
use App\Services\IpBlocking\IpRange;
use App\Services\IpBlocking\IpRuleRejected;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * IP Blocking (App\Services\IpBlocking\IpBlocker, App\Http\Middleware\EnsureIpAllowed, the classic
 * /ipblocking and the Filament page). The country service is faked (COUNTRIES below, anything else
 * fails); the cache is an in-memory store so rolled-back rules never reach the dev site's cache.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IpBlockingTest.php
 */
class IpBlockingTest extends TestCase
{
    /** Documentation addresses (public for PHP's filter) and the country the fake service gives them. */
    private const COUNTRIES = [
        '203.0.113.7' => 'AE',   // the admin, in the UAE
        '203.0.113.8' => 'AE',
        '198.51.100.9' => 'IR',
        '192.0.2.1' => 'DE',
    ];

    private const ADMIN_IP = '203.0.113.7';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array', 'ipblocking.enabled' => true, 'ipblocking.bypass' => [], 'ipblocking.ipinfo_token' => null]);
        DB::beginTransaction();
        DB::table('tbl_ip_rule')->delete();
        DB::table('tbl_config')->where('id', 1)->update(['ip_lookup_fail_block' => 0]);

        Http::fake(function (HttpRequest $request) {
            $ip = rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)));

            return isset(self::COUNTRIES[$ip])
                ? Http::response(['ip' => $ip, 'country' => self::COUNTRIES[$ip]])
                : Http::response('down', 503);
        });

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', Role::ADMIN)->orderBy('userid')->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(IpBlocker::class)->forget();

        parent::tearDown();
    }

    private function blocker(): IpBlocker
    {
        return app(IpBlocker::class);
    }

    private function rule(string $action, string $type, string $value): IpRule
    {
        return $this->blocker()->save(null, ['action' => $action, 'type' => $type, 'value' => $value], '127.0.0.1');
    }

    private function allowed(string $ip): bool
    {
        return $this->blocker()->decide($ip)->allowed;
    }

    public function test_ranges_parse_cidr_and_start_end_for_ipv4_and_ipv6(): void
    {
        $cidr = IpRange::range('203.0.113.77/24');
        $this->assertSame('203.0.113.0/24', $cidr->normalized);
        $this->assertTrue($cidr->contains('203.0.113.0'));
        $this->assertTrue($cidr->contains('203.0.113.255'));
        $this->assertFalse($cidr->contains('203.0.114.0'));
        $this->assertTrue($cidr->contains('::ffff:203.0.113.9'), 'IPv4-mapped IPv6 is the IPv4 address');

        $dash = IpRange::range('10.0.0.1 - 10.0.0.50');
        $this->assertSame('10.0.0.1-10.0.0.50', $dash->normalized);
        $this->assertTrue($dash->contains('10.0.0.50'));
        $this->assertFalse($dash->contains('10.0.0.51'));

        $v6 = IpRange::range('2001:DB8::/32');
        $this->assertSame('2001:db8::/32', $v6->normalized);
        $this->assertTrue($v6->contains('2001:db8:ffff::1'));
        $this->assertFalse($v6->contains('2001:db9::1'));
        $this->assertFalse($v6->contains('203.0.113.7'), 'an IPv4 address is never inside an IPv6 range');

        $this->assertNull(IpRange::range('10.0.0.50-10.0.0.1'), 'start after end');
        $this->assertNull(IpRange::range('10.0.0.1-2001:db8::1'), 'mixed versions');
        $this->assertNull(IpRange::range('10.0.0.0/33'));
        $this->assertNull(IpRange::range('10.0.0/8'));
        $this->assertSame('0.0.0.0/0', IpRange::range('1.2.3.4/0')->normalized);
    }

    public function test_invalid_values_and_duplicates_are_refused(): void
    {
        foreach ([['ip', '300.1.1.1'], ['ip', 'abc'], ['range', '10.0.0.1'], ['range', '10.0.0.0/40'], ['country', 'XX'], ['country', '']] as [$type, $value]) {
            try {
                $this->rule(IpRule::BLOCK, $type, $value);
                $this->fail("$type $value was accepted");
            } catch (IpRuleRejected) {
                $this->addToAssertionCount(1);
            }
        }

        $this->rule(IpRule::BLOCK, 'ip', '198.51.100.9');
        $this->expectException(IpRuleRejected::class);
        $this->rule(IpRule::ALLOW, 'ip', ' 198.51.100.9 ');
    }

    public function test_without_rules_everybody_is_let_in(): void
    {
        $this->assertTrue($this->allowed('198.51.100.9'));
        Http::assertNothingSent();
    }

    public function test_single_ip_range_and_country_blocks(): void
    {
        $this->rule(IpRule::BLOCK, 'ip', '192.0.2.1');
        $this->rule(IpRule::BLOCK, 'range', '10.20.0.0/16');
        $this->rule(IpRule::BLOCK, 'country', 'ir');

        $this->assertFalse($this->allowed('192.0.2.1'));
        $this->assertFalse($this->allowed('10.20.3.4'), 'a range rule also blocks private addresses');
        $this->assertFalse($this->allowed('198.51.100.9'), 'Iran');
        $this->assertTrue($this->allowed('203.0.113.8'), 'UAE');
        $this->assertTrue($this->allowed('10.30.0.1'), 'private address outside the range: no country');
        $this->assertTrue($this->allowed('127.0.0.1'));
    }

    public function test_ip_rules_beat_country_rules(): void
    {
        // block a country except one address
        $this->rule(IpRule::BLOCK, 'country', 'IR');
        $this->rule(IpRule::ALLOW, 'ip', '198.51.100.9');
        $this->rule(IpRule::ALLOW, 'country', 'AE');

        $this->assertTrue($this->allowed('198.51.100.9'));

        // allow only the UAE, but block one UAE address
        $this->rule(IpRule::BLOCK, 'ip', '203.0.113.8');
        $this->assertFalse($this->allowed('203.0.113.8'));
        $this->assertTrue($this->allowed('203.0.113.7'));
        $this->assertFalse($this->allowed('192.0.2.1'), 'allow-only mode: Germany matches no Allow rule');
    }

    public function test_allow_only_mode_refuses_everybody_else(): void
    {
        $this->rule(IpRule::ALLOW, 'country', 'AE');

        $this->assertTrue($this->allowed('203.0.113.8'));
        $this->assertFalse($this->allowed('192.0.2.1'));
        $this->assertSame('Not in the allowed list', $this->blocker()->decide('192.0.2.1')->reason);
        $this->assertTrue($this->allowed('192.168.1.20'), 'own network');
    }

    public function test_a_failed_lookup_lets_in_or_refuses_as_set(): void
    {
        $this->rule(IpRule::BLOCK, 'country', 'IR');

        $this->assertTrue($this->allowed('8.8.4.4'), 'service down: let in by default');

        $this->blocker()->setFailBlocks(true);
        $this->assertFalse($this->allowed('8.8.4.4'));
        $this->assertSame('Country lookup failed', $this->blocker()->decide('8.8.4.4')->reason);
    }

    public function test_countries_are_looked_up_once_per_ip(): void
    {
        $this->rule(IpRule::BLOCK, 'country', 'IR');

        $this->allowed('192.0.2.1');
        $this->allowed('192.0.2.1');
        $this->allowed('192.0.2.1');

        Http::assertSentCount(1);
    }

    public function test_bypass_list_and_kill_switch(): void
    {
        $this->rule(IpRule::BLOCK, 'country', 'IR');

        config(['ipblocking.bypass' => ['198.51.100.0/24']]);
        $this->assertTrue($this->allowed('198.51.100.9'));

        config(['ipblocking.bypass' => [], 'ipblocking.enabled' => false]);
        $this->assertTrue($this->allowed('198.51.100.9'));
    }

    public function test_the_admin_cannot_lock_themselves_out(): void
    {
        $refused = function (callable $change, string $what) {
            try {
                $change();
                $this->fail($what.' was saved');
            } catch (IpRuleRejected $e) {
                $this->assertStringContainsString('your own IP address '.self::ADMIN_IP, $e->getMessage());
            }
        };
        $save = fn (?IpRule $rule, array $input) => $this->blocker()->save($rule, $input, self::ADMIN_IP);

        $refused(fn () => $save(null, ['action' => 'block', 'type' => 'range', 'value' => '203.0.113.0/24']), 'blocking my range');
        $refused(fn () => $save(null, ['action' => 'block', 'type' => 'country', 'value' => 'AE']), 'blocking my country');
        $refused(fn () => $save(null, ['action' => 'allow', 'type' => 'country', 'value' => 'DE']), 'allow only another country');

        $uae = $save(null, ['action' => 'allow', 'type' => 'country', 'value' => 'AE']);
        $this->assertTrue($uae->exists);
        $germany = $save(null, ['action' => 'allow', 'type' => 'country', 'value' => 'DE']);
        $this->assertTrue($germany->exists, 'another Allow rule is fine while mine stays');

        // with only Germany left the site would be allow-only for Germany
        $refused(fn () => $this->blocker()->toggle($uae, self::ADMIN_IP), 'deactivating the rule that lets me in');
        $this->assertTrue($uae->active, 'a refused toggle leaves the model as it was');
        $refused(fn () => $this->blocker()->delete($uae, self::ADMIN_IP), 'deleting the rule that lets me in');
        $refused(fn () => $save($uae, ['value' => 'FR']), 'changing my country rule to another country');
        $this->assertSame('AE', $uae->value, 'a refused edit leaves the model as it was');
        $this->assertSame('AE', IpRule::find($uae->id)->value);

        // turning the only Allow rules off leaves no rules at all: everybody, me included, is let in
        $this->blocker()->toggle($germany, self::ADMIN_IP);
        $this->blocker()->toggle($uae, self::ADMIN_IP);
        $this->assertTrue($this->allowed(self::ADMIN_IP));
        $this->blocker()->toggle($uae, self::ADMIN_IP);
        $this->blocker()->toggle($germany, self::ADMIN_IP);

        config(['ipblocking.bypass' => [self::ADMIN_IP]]);
        $this->blocker()->delete($uae, self::ADMIN_IP);
        $this->assertNull(IpRule::find($uae->id), 'with my IP in the bypass list I cannot lock myself out');
    }

    public function test_the_middleware_refuses_blocked_visitors_everywhere_and_logs_them(): void
    {
        $rule = $this->rule(IpRule::BLOCK, 'country', 'IR');
        $from = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip]);

        $from('198.51.100.9')->get('/')->assertStatus(403)->assertSee('198.51.100.9')->assertSee('Access from your network is not allowed');
        $from('198.51.100.9')->get('/admin/login')->assertStatus(403);
        $from('198.51.100.9')->getJson('/ajax/ajaxupdateuserinfo')->assertStatus(403)->assertJson(['ip' => '198.51.100.9']);
        $this->assertNotSame(403, $from('198.51.100.9')->post('/webhooks/shopify/orders')->status(), 'webhooks are never checked');
        $this->assertNotSame(403, $from('198.51.100.9')->get('/up')->status());

        $this->assertNotSame(403, $from('203.0.113.8')->get('/')->status());

        $log = DB::table('tbl_ip_block_log')->where('ip', '198.51.100.9')->orderByDesc('id')->first();
        $this->assertSame('IR', $log->country);
        $this->assertSame($rule->id, (int) $log->rule_id);
        $this->assertSame(3, (int) $rule->fresh()->hits);
        $this->assertNotNull($rule->fresh()->last_hit_at);
    }

    public function test_classic_page_adds_toggles_and_deletes_rules(): void
    {
        $this->actingAs($this->admin)->withServerVariables(['REMOTE_ADDR' => self::ADMIN_IP]);

        $this->get('/ipblocking')->assertOk()->assertSee('IP Blocking')->assertSee(self::ADMIN_IP);

        $this->post('/ipblocking', ['saverule' => 1, 'action' => 'block', 'type' => 'range', 'value' => '198.51.100.0/24', 'note' => 'spam', 'active' => 1])
            ->assertRedirect('/ipblocking');
        $rule = IpRule::where('value', '198.51.100.0/24')->firstOrFail();
        $this->assertSame('spam', $rule->note);
        $this->assertSame((int) $this->admin->userid, (int) $rule->created_by);

        $this->post('/ipblocking', ['saverule' => 1, 'action' => 'allow', 'type' => 'country', 'country' => 'DE', 'active' => 1])
            ->assertSessionHas('ipblocking_error');
        $this->assertFalse(IpRule::where('value', 'DE')->exists(), 'allow-only Germany would lock the UAE admin out');

        $this->post('/ipblocking', ['togglerule' => $rule->id])->assertRedirect('/ipblocking');
        $this->assertFalse($rule->fresh()->active);

        $this->post('/ipblocking', ['blockip' => '192.0.2.1'])->assertRedirect('/ipblocking');
        $this->assertTrue(IpRule::where('type', 'ip')->where('value', '192.0.2.1')->where('action', 'block')->exists());

        $this->post('/ipblocking', ['savesettings' => 1, 'lookup_fail' => 'block']);
        $this->assertTrue($this->blocker()->failBlocks());

        $this->post('/ipblocking', ['deleterule' => $rule->id])->assertRedirect('/ipblocking');
        $this->assertNull($rule->fresh());

        $this->get('/ipblocking')->assertOk()->assertSee('192.0.2.1');
    }

    public function test_only_admins_open_the_pages(): void
    {
        $clerk = User::create([
            'username' => 'IPB Clerk', 'useremail' => 'ipb.clerk@example.com', 'password' => Hash::make('secret'), 'role' => 2, 'branch' => 0,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);

        $this->actingAs($clerk);
        $this->assertNotSame(200, $this->get('/ipblocking')->status());
        $this->assertFalse(IpBlocking::canAccess());

        $this->actingAs($this->admin);
        $this->assertTrue(IpBlocking::canAccess());
    }

    public function test_filament_page_adds_a_rule_and_refuses_a_lockout(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(IpBlocking::class)
            ->assertOk()
            ->callAction('add', ['action' => 'block', 'type' => 'country', 'country' => 'IR', 'note' => 'from panel', 'active' => true])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertTrue(IpRule::where('type', 'country')->where('value', 'IR')->exists());

        // the test client is 127.0.0.1 (loopback, never refused), so the guard is exercised through the service above
        Livewire::test(IpBlocking::class)
            ->call('blockIp', '198.51.100.9')
            ->assertNotified();
        $this->assertTrue(IpRule::where('value', '198.51.100.9')->exists());
    }

    public function test_artisan_command_switches_everything_off(): void
    {
        $this->rule(IpRule::BLOCK, 'country', 'IR');
        $this->assertFalse($this->allowed('198.51.100.9'));

        $this->artisan('ej:ip-blocking', ['do' => 'check', 'arg' => '198.51.100.9'])->expectsOutputToContain('BLOCKED')->assertSuccessful();
        $this->artisan('ej:ip-blocking', ['do' => 'off'])->assertSuccessful();

        $this->assertTrue($this->allowed('198.51.100.9'));
        $this->assertSame(0, IpRule::where('active', true)->count());
    }
}
