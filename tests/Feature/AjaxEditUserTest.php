<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ajaxedit type 1 (the edit-user modal of /viewusers) answers only the columns the modal fills — never the
 * password hash, remember token, IP or notes — and only to a user who may edit users.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AjaxEditUserTest.php
 */
class AjaxEditUserTest extends TestCase
{
    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->target = User::create([
            'username' => 'AEU Target', 'useremail' => 'aeu.target@example.com', 'password' => Hash::make('secret'), 'role' => Role::ADMIN, 'branch' => 0,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '10.1.2.3', 'info' => '', 'notes' => 'private note', 'color' => '', 'dppicid' => 0,
            'remember_token' => 'aeu-remember-token',
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_edit_user_modal_gets_only_the_columns_it_fills(): void
    {
        $this->actingAs(User::where('role', Role::ADMIN)->orderBy('userid')->firstOrFail());

        $response = $this->get('/ajax/ajaxedit?type=1&id='.$this->target->userid)->assertOk();
        $data = $response->json();

        $this->assertSame((int) $this->target->userid, (int) $data['userid']);
        $this->assertSame('AEU Target', $data['username']);
        $this->assertSame('aeu.target@example.com', $data['useremail']);
        $this->assertSame(['userid', 'username', 'useremail', 'branch', 'role', '_edit_tokens', '_edit_presence'], array_keys($data));

        $body = $response->getContent();
        foreach ([$this->target->password, 'aeu-remember-token', '10.1.2.3', 'private note'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_a_user_who_may_not_edit_users_is_refused(): void
    {
        $role = Role::create(['name' => 'AEU no users', 'allowedurls' => 'dailyreport.php']);
        $clerk = User::create([
            'username' => 'AEU Clerk', 'useremail' => 'aeu.clerk@example.com', 'password' => Hash::make('secret'), 'role' => $role->id, 'branch' => 0,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);

        $this->actingAs($clerk)->get('/ajax/ajaxedit?type=1&id='.$this->target->userid)->assertForbidden();
    }
}
