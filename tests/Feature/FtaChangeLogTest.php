<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemAuditLog;
use App\Models\User;
use App\Services\ChangeLog;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F17: the system audit log (App\Services\ChangeLog) — settings, parties, users, roles, ...
 * caught at the database connection whatever writes them, secrets masked, self-moving columns left out,
 * logins and failed logins, and the log in both UIs with a CSV export.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaChangeLogTest.php
 */
class FtaChangeLogTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        ChangeLog::reset();
        $this->admin = User::where('role', 1)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** @return list<object> the log rows written since $since (id) */
    private function logged(int $since, ?string $area = null): array
    {
        return DB::table('tbl_change_log')->where('id', '>', $since)->when($area, fn ($q) => $q->where('area', $area))->orderBy('id')->get()->all();
    }

    private function lastId(): int
    {
        return (int) DB::table('tbl_change_log')->max('id');
    }

    public function test_settings_and_parties_are_logged_whatever_writes_them(): void
    {
        $this->actingAs($this->admin);
        $start = $this->lastId();

        $oldTrn = (string) DB::table('tbl_config')->where('id', 1)->value('trn');
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100777888900003', 'vat_rate' => 5]);
        DB::table('tbl_config')->where('id', 1)->update(['metal_rate' => 391.25]); // the live gold rate: not logged
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100777888900003']); // nothing changed: not logged

        $settings = $this->logged($start, 'Settings');
        $this->assertCount(1, $settings);
        $this->assertSame(['Edited', 'tbl_config', '1', (int) $this->admin->userid], [$settings[0]->action, $settings[0]->table_name, $settings[0]->record_id, (int) $settings[0]->user_id]);
        $this->assertStringContainsString('trn: '.($oldTrn === '' ? '(blank)' : $oldTrn).' → 100777888900003', $settings[0]->summary);

        $start = $this->lastId();
        $party = $this->row('tbl_party', ['party_name' => 'Log Party', 'type' => 1, 'contact_number' => '0512', 'currency' => 1, 'branch' => 1, 'trn' => '']);
        DB::table('tbl_party')->where('id', $party)->update(['trn' => '100123123100003', 'country' => 'IN']);
        DB::table('tbl_party')->where('id', $party)->delete();

        $rows = $this->logged($start, 'Party');
        $this->assertSame(['Added', 'Edited', 'Deleted'], array_column($rows, 'action'));
        $this->assertSame(array_fill(0, 3, 'Log Party'), array_column($rows, 'label'));
        $this->assertStringContainsString('party_name: Log Party', $rows[0]->summary);
        $this->assertStringContainsString('trn: (blank) → 100123123100003', $rows[1]->summary);
        $this->assertStringContainsString('country: AE → IN', $rows[1]->summary);
        $this->assertSame((string) $party, $rows[2]->record_id);
    }

    public function test_secrets_are_masked_and_activity_is_left_out(): void
    {
        $start = $this->lastId();
        $user = $this->row('tbl_user', ['username' => 'loguser', 'useremail' => 'loguser@example.test', 'password' => Hash::make('first-pass-1'), 'branch' => 0, 'role' => 2,
            'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'deleted' => 0, 'dppicid' => 0]);
        DB::table('tbl_user')->where('userid', $user)->update(['last_activity' => now()->addMinute(), 'ipv4' => '10.0.0.9']); // activity: not logged
        DB::table('tbl_user')->where('userid', $user)->update(['password' => Hash::make('second-pass-2'), 'role' => 3]);

        $rows = $this->logged($start, 'User');
        $this->assertSame(['Added', 'Edited'], array_column($rows, 'action'));
        $this->assertStringContainsString('password: •••', $rows[0]->summary);
        $this->assertStringContainsString('password: ••• → changed', $rows[1]->summary);
        $this->assertStringContainsString('role: 2 → 3', $rows[1]->summary);
        $this->assertStringNotContainsString('$2y$', $rows[0]->changes_json.$rows[1]->changes_json, 'no password hash in the log');

        // a role's pages: what was added and removed
        $role = $this->row('tbl_role', ['name' => 'Log Role', 'allowedurls' => 'viewinvoices.php,viewbills.php']);
        $start = $this->lastId();
        DB::table('tbl_role')->where('id', $role)->update(['allowedurls' => 'viewinvoices.php,vatreport.php']);
        $this->assertSame('pages: −viewbills.php → +vatreport.php', $this->logged($start, 'Role')[0]->summary);
    }

    public function test_logins_and_failed_logins_are_logged(): void
    {
        $user = $this->row('tbl_user', ['username' => 'loginuser', 'useremail' => 'loginuser@example.test', 'password' => Hash::make('right-pass-1'), 'branch' => 0, 'role' => 1,
            'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'deleted' => 0, 'dppicid' => 0]);
        $start = $this->lastId();

        $this->post('/login', ['member_email' => 'loginuser@example.test', 'member_password' => 'wrong-pass']);
        $this->post('/login', ['member_email' => 'nobody@example.test', 'member_password' => 'x']);
        $this->post('/login', ['member_email' => 'loginuser@example.test', 'member_password' => 'right-pass-1']);

        $rows = $this->logged($start, 'Login');
        $this->assertSame(['Failed login', 'Failed login', 'Login'], array_column($rows, 'action'));
        $this->assertSame([(int) $user, 0, (int) $user], array_map(fn ($r) => (int) $r->user_id, $rows));
        $this->assertSame(['loginuser@example.test', 'nobody@example.test', 'loginuser'], array_column($rows, 'label'));
    }

    public function test_the_log_goes_with_its_transaction(): void
    {
        $start = $this->lastId();
        try {
            DB::transaction(function () {
                $this->row('tbl_party', ['party_name' => 'Rolled Back Party', 'type' => 1, 'contact_number' => '0513', 'currency' => 1, 'branch' => 1]);
                throw new \RuntimeException('the save failed');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->logged($start), 'a change that was rolled back leaves no log row');

        // insertGetId() still returns the new row's id, not the log row's
        $id = DB::table('tbl_role')->insertGetId(['name' => 'Id Role', 'allowedurls' => '']);
        $this->assertSame('Id Role', DB::table('tbl_role')->where('id', $id)->value('name'));
        $this->assertSame('Id Role', $this->logged($start, 'Role')[0]->label);
    }

    public function test_both_pages_and_the_csv(): void
    {
        $this->actingAs($this->admin);
        $party = $this->row('tbl_party', ['party_name' => 'Page Log Party', 'type' => 2, 'contact_number' => '0612', 'currency' => 1, 'branch' => 1]);
        ChangeLog::exported('FTA Audit File', 'FAF_TEST.csv', str_repeat('a', 64));

        $this->get('/systemauditlog')->assertOk()->assertSee('System Audit Log')->assertSee('Page Log Party')->assertSee('FTA Audit File: FAF_TEST.csv');
        $this->get('/systemauditlog?area=File')->assertOk()->assertDontSee('<td>Page Log Party', false); // the layout's party list has every party

        $csv = $this->get('/systemauditlog?export=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringStartsWith('Time,User,IP,Via,Area,Action,Record,Changes', $csv);
        $this->assertStringContainsString('"Page Log Party #'.$party.'"', $csv);

        $this->get('/auditlog?export=csv&period=this_year')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(SystemAuditLog::class)->assertSee('Page Log Party')->set('filters.area', 'File')->assertDontSee('Page Log Party')->assertSee('FAF_TEST.csv');

        // admins only
        $clerk = User::where('role', '<>', 1)->first();
        if ($clerk) {
            $this->actingAs($clerk)->get('/systemauditlog')->assertRedirect();
        }
    }
}
