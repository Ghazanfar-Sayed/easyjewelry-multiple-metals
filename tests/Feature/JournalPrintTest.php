<?php

namespace Tests\Feature;

use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Models\Journal;
use App\Models\User;
use App\Services\JournalEntryService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The printable journal voucher (port-era addition): Classic /journalprint?id= and the panel's
 * /admin/print/journal/{id} render the same sheet of the whole entry (any row id opens it), record
 * a 'Printed' journal audit, and refuse a user without journal.print, one printing somebody else's
 * entry (without "documents of all users") and a branch user outside the entry's branch:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/JournalPrintTest.php
 */
class JournalPrintTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    /** account ids A..C (currency 1, the first branch) */
    private array $acc = [];

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'amount_accuracy' => 2]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->tag = 'JPT'.random_int(100000, 999999);
        foreach (['A', 'B', 'C'] as $name) {
            $this->acc[$name] = $this->row('tbl_account', ['name' => $this->tag.' Account '.$name, 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    private function create(array $lines, array $header = [], ?int $creator = null): int
    {
        $header += ['date' => '15/06/2026', 'branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'memo' => $this->tag.' memo'];
        $input = array_map(fn ($l) => ['account' => (string) $this->acc[$l[0]], 'debit' => $l[1], 'credit' => $l[2]], $lines);

        return app(JournalEntryService::class)->create($header, $input, $creator ?? (int) $this->admin->userid);
    }

    /** A signed-in user of a role with these legacy pages (allowedurls) and permissions (tbl_role_permission). */
    private function userWith(string $allowedurls, array $permissions = [], ?int $branch = null): User
    {
        $role = $this->row('tbl_role', ['name' => 'JPT role '.uniqid(), 'allowedurls' => $allowedurls]);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
        }
        $id = $this->row('tbl_user', ['username' => 'jpt'.uniqid(), 'useremail' => uniqid('jpt').'@example.test', 'password' => bcrypt('x'),
            'branch' => $branch ?? $this->branch, 'role' => $role, 'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]);
        LegacyAccess::flush();

        return User::where('userid', $id)->firstOrFail();
    }

    private function rowIds(int $entryNo): array
    {
        return DB::table('tbl_journal')->where('entry_no', $entryNo)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_the_voucher_prints_from_both_uis_and_is_audited(): void
    {
        $entryNo = $this->create([['A', 100, null], ['B', 50, null], ['C', null, 150]]);
        $second = $this->rowIds($entryNo)[1];

        // any row id of the entry prints the whole entry (as /viewjournal)
        $this->get('/journalprint?id='.$second)->assertOk()
            ->assertSee('Journal Voucher')
            ->assertSee('JV-'.$entryNo)
            ->assertSee($this->tag.' Account A')->assertSee($this->tag.' Account B')->assertSee($this->tag.' Account C')
            ->assertSee('150.00')->assertSee('Balanced')->assertSee('One hundred fifty')
            ->assertSee($this->tag.' memo');

        $this->get(route('admin.print.journal', $second))->assertOk()
            ->assertSee('Journal Voucher')->assertSee('JV-'.$entryNo)
            ->assertSee($this->tag.' Account B')->assertSee('150.00');

        // each print is recorded in the journal audit log
        $this->assertSame(2, DB::table('tbl_journal_audit')->where(['journal_id' => $entryNo, 'action' => 'Printed'])->count());

        // the view page of each UI links its print
        $this->get('/viewjournal?id='.$entryNo)->assertOk()
            ->assertSee('href="'.url('/journalprint?id='.$entryNo).'"', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(ViewJournal::class, ['record' => $entryNo])
            ->assertActionHasUrl('print', route('admin.print.journal', $entryNo));
    }

    public function test_the_journals_list_of_both_uis_prints_each_row(): void
    {
        $user = $this->userWith('viewjournal.php,viewjournals.php,journalprint.php', ['journal.view', 'journal.print']);
        $own = $this->create([['A', 100, null], ['C', null, 100]], ['date' => date('d/m/Y')], (int) $user->userid);
        $other = $this->create([['A', 60, null], ['C', null, 60]], ['date' => date('d/m/Y')]);
        $link = fn (int $entry) => 'href="'.url('/journalprint?id='.$entry).'"';
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/viewjournals?fromdate=&todate=')->assertOk()->assertSee($link($own), false)->assertSee($link($other), false);
        Livewire::actingAs($this->admin)->test(ListJournals::class)
            ->assertTableActionHasUrl('print', route('admin.print.journal', $own), Journal::findOrFail($own))
            ->assertTableActionVisible('print', Journal::findOrFail($other));

        // a role prints its own entries; without journal.print nobody's
        $viewer = $this->userWith('viewjournal.php,viewjournals.php', ['journal.view', 'documents.all_users']);
        foreach ([[$user, true], [$viewer, false]] as [$who, $prints]) {
            $page = $this->actingAs($who)->get('/viewjournals?fromdate=&todate=')->assertOk()->assertDontSee($link($other), false);
            $prints ? $page->assertSee($link($own), false) : $page->assertDontSee($link($own), false);
            $list = Livewire::actingAs($who)->test(ListJournals::class);
            $prints ? $list->assertTableActionVisible('print', Journal::findOrFail($own)) : $list->assertTableActionHidden('print', Journal::findOrFail($own));
        }
        $this->actingAs($user);
        Livewire::test(ListJournals::class)->assertTableActionHidden('print', Journal::findOrFail($other));
    }

    public function test_a_foreign_currency_entry_shows_the_home_total(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'JPU', 'exchange_rate' => 3.5]);
        $entryNo = $this->create([['A', 100, null], ['C', null, 100]], ['currency' => $usd, 'exchangerate' => 3.5]);

        $this->get('/journalprint?id='.$entryNo)->assertOk()
            ->assertSee('JPU')->assertSee('Home-currency total')->assertSee('350.00');
        $this->get(route('admin.print.journal', $entryNo))->assertOk()->assertSee('Home-currency total');
    }

    public function test_a_role_needs_the_print_permission_and_its_own_entry(): void
    {
        $user = $this->userWith('viewjournal.php,viewjournals.php,journalprint.php');
        $own = $this->create([['A', 100, null], ['C', null, 100]], [], (int) $user->userid);
        $other = $this->create([['A', 60, null], ['C', null, 60]]);

        // without journal.print both UIs refuse (Classic at allowed.url, the panel at the sheet's guard)
        $this->actingAs($user)->get('/journalprint?id='.$own)->assertRedirect('/');
        $this->actingAs($user)->get(route('admin.print.journal', $own))->assertRedirect('/admin');

        // with journal.print the user's own entry prints
        DB::table('tbl_role_permission')->insert(['role_id' => $user->role, 'permission' => 'journal.print']);
        LegacyAccess::flush();
        $this->actingAs($user)->get('/journalprint?id='.$own)->assertOk()->assertSee('JV-'.$own);
        $this->actingAs($user)->get(route('admin.print.journal', $own))->assertOk()->assertSee('JV-'.$own);

        // somebody else's entry: only with "documents of all users"
        $this->actingAs($user)->get('/journalprint?id='.$other)->assertRedirect('/');
        $this->actingAs($user)->get(route('admin.print.journal', $other))->assertRedirect('/admin');
        DB::table('tbl_role_permission')->insert(['role_id' => $user->role, 'permission' => 'documents.all_users']);
        LegacyAccess::flush();
        $this->actingAs($user)->get('/journalprint?id='.$other)->assertOk();

        $this->assertSame(0, DB::table('tbl_journal_audit')->where(['journal_id' => $other, 'action' => 'Printed'])->count() - 1, 'only the successful print is audited');

        // the View Journal page hides its Print action without journal.print
        $viewer = $this->userWith('viewjournal.php,viewjournals.php', ['journal.view']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($viewer)->test(ViewJournal::class, ['record' => $own])->assertActionHidden('print');
    }

    public function test_a_branch_user_prints_the_journals_of_their_branch_only(): void
    {
        $otherBranch = $this->row('tbl_branch', ['name' => $this->tag.' Branch']);
        $outsider = $this->userWith('viewjournal.php,journalprint.php', ['journal.print', 'documents.all_users'], $otherBranch);
        $entryNo = $this->create([['A', 100, null], ['C', null, 100]]);

        // the branch scoping of /viewjournal, reproduced on the print pages
        $this->actingAs($outsider)->get('/viewjournal?id='.$entryNo)->assertOk()->assertSee('Journal not found');
        $this->actingAs($outsider)->get('/journalprint?id='.$entryNo)->assertRedirect('/');
        $this->actingAs($outsider)->get(route('admin.print.journal', $entryNo))->assertRedirect('/admin');
    }

    public function test_a_missing_entry_404s_and_a_missing_id_redirects(): void
    {
        $this->get('/journalprint?id=99999999')->assertNotFound();
        $this->get(route('admin.print.journal', 99999999))->assertNotFound();
        $this->get('/journalprint')->assertRedirect('/');
    }
}
