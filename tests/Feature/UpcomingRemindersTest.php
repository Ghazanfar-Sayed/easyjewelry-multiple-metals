<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UpcomingReminders;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The reminder box of the Filament topbar and the classic navbar chips.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/UpcomingRemindersTest.php
 */
class UpcomingRemindersTest extends TestCase
{
    /** A role id no real role uses, so nothing else has this role's page list cached. */
    private const ROLE_WITHOUT_REMINDERS = 987654;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        DB::table('tbl_reminder')->delete();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function remind(int $daysFromToday, string $memo): void
    {
        DB::table('tbl_reminder')->insert([
            'date' => date('Y-m-d', strtotime($daysFromToday.' days')),
            'memo' => $memo,
            'creator' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function admin(): User
    {
        return User::query()->where('role', 1)->firstOrFail();
    }

    private function box(?User $user = null): string
    {
        Auth::login($user ?? $this->admin());

        return view('filament.reminders')->render();
    }

    public function test_only_reminders_still_to_come_are_listed_nearest_first(): void
    {
        $this->remind(9, 'later');
        $this->remind(-1, 'yesterday');
        $this->remind(0, 'today');
        $this->remind(1, 'tomorrow');

        $this->assertSame(['today', 'tomorrow', 'later'], array_column(UpcomingReminders::all(), 'memo'));
    }

    public function test_reminders_keep_the_legacy_wording(): void
    {
        $this->remind(0, 'today');
        $this->remind(1, '   ');
        $this->remind(9, 'later');

        [$today, $tomorrow, $later] = UpcomingReminders::all();

        $this->assertSame(['Today', true], [$today->days, $today->urgent]);
        $this->assertSame(['1 Day', false, 'No memo'], [$tomorrow->days, $tomorrow->urgent, $tomorrow->memo]);
        $this->assertSame(['9 Days', date('d/m/Y', strtotime('9 days'))], [$later->days, $later->date]);
    }

    public function test_reminders_due_on_the_same_day_keep_the_order_they_were_written_in(): void
    {
        $this->remind(2, 'first');
        $this->remind(2, 'second');
        $this->remind(2, 'third');

        $this->assertSame(['first', 'second', 'third'], array_column(UpcomingReminders::all(), 'memo'));
    }

    public function test_the_box_says_so_when_there_is_nothing_to_remind(): void
    {
        $html = $this->box();

        $this->assertStringContainsString('No upcoming reminders', $html);
        $this->assertStringNotContainsString('ej-reminders__chip', $html);
        $this->assertStringNotContainsString('Show more', $html);
    }

    public function test_three_reminders_need_no_show_more(): void
    {
        $this->remind(1, 'one');
        $this->remind(2, 'two');
        $this->remind(3, 'three');

        $html = $this->box();

        $this->assertSame(3, substr_count($html, 'ej-reminders__memo'));
        $this->assertStringNotContainsString('Show more', $html);
        $this->assertStringNotContainsString('x-show="expanded"', $html);
    }

    public function test_a_fourth_reminder_folds_away_behind_show_more(): void
    {
        foreach (['one', 'two', 'three', 'four', 'five'] as $i => $memo) {
            $this->remind($i + 1, 'reminder-'.$memo);
        }

        $html = $this->box();

        // three in the bar
        $this->assertSame(3, substr_count($html, 'ej-reminders__memo'));
        $this->assertStringNotContainsString('ej-reminders__memo">reminder-four', $html);

        // the other two only in the panel, behind the toggle that counts them
        $this->assertSame(2, substr_count($html, 'x-show="expanded"'));
        $this->assertStringContainsString('ej-reminders__text">reminder-four', $html);
        $this->assertStringContainsString('ej-reminders__text">reminder-five', $html);
        $this->assertStringContainsString('Show more (2)', $html);
    }

    public function test_a_memo_cannot_inject_markup_into_the_topbar(): void
    {
        $this->remind(1, '<script>alert(1)</script>');

        $html = $this->box();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
    }

    public function test_only_a_role_that_may_open_the_list_gets_links(): void
    {
        $this->remind(1, 'pay the rent');

        $this->assertStringContainsString('href="'.url('/admin/reminders').'"', $this->box());
        $this->assertStringContainsString('View all reminders', $this->box());

        // Same as the classic navbar: the reminder still shows, it just leads nowhere.
        $restricted = (new User)->forceFill(['id' => 1, 'role' => self::ROLE_WITHOUT_REMINDERS]);
        $html = $this->box($restricted);

        $this->assertStringContainsString('pay the rent', $html);
        $this->assertStringNotContainsString('href="'.url('/admin/reminders').'"', $html);
        $this->assertStringNotContainsString('View all reminders', $html);
    }

    public function test_the_box_is_in_the_panel_topbar(): void
    {
        $this->remind(1, 'pay the rent');

        $this->actingAs($this->admin())
            ->get('/admin/reminders')
            ->assertOk()
            ->assertSee('ej-reminders__box', false)
            ->assertSee('pay the rent');
    }

    public function test_the_classic_navbar_still_shows_the_nearest_three(): void
    {
        foreach (['one', 'two', 'three', 'four'] as $i => $memo) {
            $this->remind($i + 1, 'reminder-'.$memo);
        }

        $this->actingAs($this->admin())
            ->get('/viewreminders')
            ->assertOk()
            ->assertSee('<span class="reminder-memo">reminder-three</span>', false)
            ->assertDontSee('<span class="reminder-memo">reminder-four</span>', false);
    }
}
