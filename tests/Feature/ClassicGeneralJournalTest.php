<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * General journal lines (phase 2a, Classic UI): /enterjournal and /editjournal post N debit / credit
 * lines through JournalEntryService, /viewjournals lists ONE row per entry with summary cards and
 * filters, /viewjournal shows the whole entry from any of its row ids. Runs against the MySQL dev
 * database inside a rolled-back transaction (CSRF is skipped when APP_ENV=testing):
 *
 *   APP_ENV=testing php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ClassicGeneralJournalTest.php
 */
class ClassicGeneralJournalTest extends TestCase
{
    use InsertsLegacyRows;

    private JournalEntryService $service;

    private User $admin;

    private int $branch;

    /** account ids A..D (currency 1, the first branch) */
    private array $acc = [];

    private int $party;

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

        $this->service = app(JournalEntryService::class);
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->tag = 'GJT'.random_int(100000, 999999);
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->acc[$name] = $this->row('tbl_account', ['name' => $this->tag.' Account '.$name, 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        }
        $this->party = $this->row('tbl_party', ['party_name' => $this->tag.' Party', 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        CorporateTaxService::forgetLocks();

        parent::tearDown();
    }

    // ---- helpers --------------------------------------------------------------------------------

    private function key(string $name): string
    {
        return $name === 'P' ? 'P-'.$this->party : (string) $this->acc[$name];
    }

    /** lines[] as the form posts them: [['A', 100, null], ['C', null, 150]] (account, debit, credit). */
    private function lines(array $lines): array
    {
        $out = [];
        foreach ($lines as $i => [$name, $debit, $credit]) {
            $out[$i] = ['account' => $name === '' ? '' : $this->key($name), 'debit' => $debit ?? '', 'credit' => $credit ?? ''];
        }

        return $out;
    }

    private function enterPost(array $lines, array $overrides = []): array
    {
        return $overrides + [
            'saveenterjournal' => '1', 'date' => '15/06/2026', 'enterjournalbranch' => $this->branch, 'currency' => 1,
            'exchangerateenterjournal' => 1, 'memo' => $this->tag.' memo', 'lines' => $this->lines($lines),
        ];
    }

    private function create(array $lines, array $header = []): int
    {
        $header += ['date' => '15/06/2026', 'branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'memo' => $this->tag.' memo'];
        $input = array_map(fn ($l) => ['account' => $this->key($l[0]), 'debit' => $l[1], 'credit' => $l[2]], $lines);

        return $this->service->create($header, $input, (int) $this->admin->userid);
    }

    private function rows(int $entryNo): array
    {
        return DB::table('tbl_journal')->where('entry_no', $entryNo)->orderBy('id')->get()->all();
    }

    private function tokenIn(string $html): ?string
    {
        return preg_match('/name="'.EditGuard::FIELD.'" value="([^"]+)" data-edit-guard="journal"/', $html, $m) ? html_entity_decode($m[1]) : null;
    }

    /** The flashed validation message of $key (assertSessionHasErrors() would drop the bag before reopen()). */
    private function flashedError(string $key): ?string
    {
        $bag = session('errors');
        if (is_array($bag)) {
            return $bag['default']['messages'][$key][0] ?? null;
        }

        return $bag ? $bag->getBag('default')->first($key) : null;
    }

    /** GET $url with the errors and old input the last redirect flashed (the test client keeps no session cookie). */
    private function reopen(string $url)
    {
        return $this->withSession(['_old_input' => session('_old_input'), 'errors' => session('errors')])->get($url);
    }

    private function statValue(string $html, string $stat): string
    {
        return preg_match('/data-stat="'.$stat.'">([^<]*)</', $html, $m) ? trim($m[1]) : '';
    }

    // ---- /enterjournal --------------------------------------------------------------------------

    public function test_the_entry_form_renders_with_two_empty_lines(): void
    {
        $html = $this->get('/enterjournal?branch='.$this->branch)->assertOk()
            ->assertSee('Enter Journal')->assertSee('id="saveenterjournal" name="saveenterjournal"', false)->assertSee('id="gj-add-line"', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'name="lines[0][account]"') + substr_count($html, 'name="lines[1][account]"'));
        $this->assertStringContainsString('name="enterjournalbranch" value="'.$this->branch.'"', $html);
        $this->assertStringContainsString('id="gj-line-template"', $html);
    }

    public function test_a_three_line_entry_is_posted_as_one_entry(): void
    {
        $this->post('/enterjournal?branch='.$this->branch, $this->enterPost([['A', 100, null], ['B', 50, null], ['C', null, 150]]))
            ->assertRedirect('/viewjournals')->assertSessionHasNoErrors();

        $rows = DB::table('tbl_journal')->where('memo', $this->tag.' memo')->orderBy('id')->get()->all();
        $this->assertCount(2, $rows);
        $entryNo = (int) $rows[0]->id;
        $this->assertSame([$entryNo, $entryNo], array_map(fn ($r) => (int) $r->entry_no, $rows));
        // C -> A 100, C -> B 50 (from = credit, to = debit)
        $this->assertSame([[$this->acc['C'], $this->acc['A'], 100.0], [$this->acc['C'], $this->acc['B'], 50.0]],
            array_map(fn ($r) => [(int) $r->from_account, (int) $r->to_account, (float) $r->amount], $rows));
        $this->assertSame('2026-06-15', (string) $rows[0]->date);
        $this->assertSame($this->branch, (int) $rows[0]->branch);
        $this->assertSame(1, DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->count());
    }

    public function test_an_unbalanced_entry_is_refused_with_its_message(): void
    {
        $this->get('/enterjournal?branch='.$this->branch)->assertOk(); // the user opens the form first
        $this->from('/enterjournal?branch='.$this->branch)
            ->post('/enterjournal?branch='.$this->branch, $this->enterPost([['A', 100, null], ['C', null, 90]]))
            ->assertRedirect('/enterjournal?branch='.$this->branch);
        $this->assertSame('Debits (100.00) and credits (90.00) do not balance: the difference is 10.00.', $this->flashedError('lines'));
        $this->assertSame(0, DB::table('tbl_journal')->where('memo', $this->tag.' memo')->count());

        // the form comes back with what was typed and the message
        $html = $this->reopen('/enterjournal?branch='.$this->branch)->assertOk()->getContent();
        $this->assertStringContainsString('do not balance', $html);
        $this->assertStringContainsString('data-value="'.$this->acc['C'].'"', $html);
        $this->assertStringContainsString('name="lines[1][credit]" value="90"', $html);
    }

    public function test_a_line_without_an_account_is_marked(): void
    {
        $this->get('/enterjournal?branch='.$this->branch)->assertOk();
        $this->from('/enterjournal?branch='.$this->branch)
            ->post('/enterjournal?branch='.$this->branch, $this->enterPost([['A', 100, null], ['', null, 100]]));
        $this->assertSame('Line 2: choose an account or a party.', $this->flashedError('lines.1'));

        $html = $this->reopen('/enterjournal?branch='.$this->branch)->getContent();
        $this->assertStringContainsString('gj-line gj-line-invalid', $html);
        $this->assertStringContainsString('Line 2: choose an account or a party.', $html);
    }

    public function test_a_closed_period_needs_the_closing_password(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => '12-31', 'closing_password' => Hash::make('close1234')]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        $post = $this->enterPost([['A', 10, null], ['P', null, 10]], ['date' => '01/06/2025']);

        $this->from('/enterjournal?branch='.$this->branch)->post('/enterjournal?branch='.$this->branch, $post)
            ->assertRedirect('/enterjournal?branch='.$this->branch)->assertSessionHas('swal.title', 'Closed period !');
        $this->assertSame(0, DB::table('tbl_journal')->where('memo', $this->tag.' memo')->count());

        ClosingDate::instance()->refresh();
        $this->post('/enterjournal?branch='.$this->branch, $post + ['closing_password' => 'close1234'])->assertRedirect('/viewjournals');
        $this->assertSame(1, DB::table('tbl_journal')->where('memo', $this->tag.' memo')->count());
    }

    public function test_the_legacy_one_row_post_still_works(): void
    {
        $this->post('/enterjournal', ['saveenterjournal' => 1, 'date' => '15/06/2026', 'from_account' => (string) $this->acc['B'], 'to_account' => 'P-'.$this->party,
            'currency' => 1, 'exchangerateenterjournal' => 1, 'memo' => $this->tag.' memo', 'amount' => 75, 'enterjournalbranch' => $this->branch])
            ->assertRedirect('/viewjournals');

        $row = DB::table('tbl_journal')->where('memo', $this->tag.' memo')->first();
        $this->assertSame([$this->acc['B'], 0, $this->party, 1, 75.0], [(int) $row->from_account, (int) $row->from_party, (int) $row->to_account, (int) $row->to_party, (float) $row->amount]);
    }

    // ---- /editjournal ---------------------------------------------------------------------------

    public function test_editing_grows_and_shrinks_the_entry(): void
    {
        $entryNo = $this->create([['A', 100, null], ['C', null, 100]]);

        $html = $this->get('/editjournal?id='.$entryNo)->assertOk()
            ->assertSee('Edit Journal')->assertSee('id="saveeditjournal" name="saveeditjournal"', false)->getContent();
        $this->assertStringContainsString('name="journalnumber" id="journalnumber" value="'.$entryNo.'"', $html);
        $this->assertStringContainsString('data-value="'.$this->acc['A'].'"', $html);
        $this->assertStringContainsString('data-value="'.$this->acc['C'].'"', $html);

        // grow: Dr A 60, Dr B 40 / Cr C 70, Cr D 30 -> C->A 60, C->B 10, D->B 30
        $post = ['saveeditjournal' => '1', 'date' => '20/06/2026', 'currency' => 1, 'exchangerateeditjournal' => 1, 'memo' => $this->tag.' grown',
            EditGuard::FIELD => $this->tokenIn($html),
            'lines' => $this->lines([['A', 60, null], ['B', 40, null], ['C', null, 70], ['D', null, 30]])];
        $this->post('/editjournal?id='.$entryNo, $post)->assertRedirect('/viewjournals')->assertSessionHasNoErrors();

        $rows = $this->rows($entryNo);
        $this->assertCount(3, $rows);
        $this->assertSame($entryNo, (int) $rows[0]->id, 'the Journal # (first row id) is kept');
        $this->assertSame([['C', 'A', 60.0], ['C', 'B', 10.0], ['D', 'B', 30.0]], array_map(fn ($r) => [
            array_search((int) $r->from_account, $this->acc, true), array_search((int) $r->to_account, $this->acc, true), (float) $r->amount], $rows));
        $this->assertSame(['2026-06-20', $this->tag.' grown'], [(string) $rows[2]->date, (string) $rows[2]->memo]);

        // shrink back to two lines from a NON-first row id: the page redirects to the entry key
        $this->get('/editjournal?id='.$rows[2]->id)->assertRedirect('/editjournal?id='.$entryNo);
        $html = $this->get('/editjournal?id='.$entryNo)->assertOk()->getContent();
        // four lines + the "Add line" template
        $this->assertSame(5, substr_count($html, 'class="gj-account" name="lines['));
        $post = ['lines' => $this->lines([['B', 25, null], ['D', null, 25]]), 'memo' => $this->tag.' shrunk', EditGuard::FIELD => $this->tokenIn($html)] + $post;
        $this->post('/editjournal?id='.$entryNo, $post)->assertRedirect('/viewjournals');

        $rows = $this->rows($entryNo);
        $this->assertCount(1, $rows);
        $this->assertSame([$entryNo, $this->acc['D'], $this->acc['B'], 25.0], [(int) $rows[0]->id, (int) $rows[0]->from_account, (int) $rows[0]->to_account, (float) $rows[0]->amount]);
    }

    public function test_an_unbalanced_edit_changes_nothing(): void
    {
        $entryNo = $this->create([['A', 100, null], ['C', null, 100]]);
        $html = $this->get('/editjournal?id='.$entryNo)->getContent();

        $this->from('/editjournal?id='.$entryNo)->post('/editjournal?id='.$entryNo, ['saveeditjournal' => '1', 'date' => '15/06/2026', 'currency' => 1,
            'exchangerateeditjournal' => 1, 'memo' => 'changed', EditGuard::FIELD => $this->tokenIn($html),
            'lines' => $this->lines([['A', 100, null], ['C', null, 60]])])
            ->assertRedirect('/editjournal?id='.$entryNo)->assertSessionHasErrors('lines');

        $this->assertSame([[$this->acc['C'], $this->acc['A'], 100.0, $this->tag.' memo']],
            array_map(fn ($r) => [(int) $r->from_account, (int) $r->to_account, (float) $r->amount, (string) $r->memo], $this->rows($entryNo)));
    }

    public function test_a_stale_edit_form_is_refused(): void
    {
        $entryNo = $this->create([['A', 100, null], ['C', null, 100]]);
        $token = $this->tokenIn($this->get('/editjournal?id='.$entryNo)->getContent());
        $this->service->update($entryNo, ['date' => '15/06/2026', 'currency' => 1, 'memo' => 'meanwhile'],
            [['account' => $this->key('A'), 'debit' => 5, 'credit' => null], ['account' => $this->key('C'), 'debit' => null, 'credit' => 5]], (int) $this->admin->userid);

        $this->from('/editjournal?id='.$entryNo)->post('/editjournal?id='.$entryNo, ['saveeditjournal' => '1', 'date' => '15/06/2026', 'currency' => 1,
            'exchangerateeditjournal' => 1, 'memo' => 'stale', EditGuard::FIELD => $token,
            'lines' => $this->lines([['A', 100, null], ['C', null, 100]])])
            ->assertRedirect('/editjournal?id='.$entryNo)->assertSessionHas('swal.title', 'Not saved !');
        $this->assertSame('meanwhile', (string) $this->rows($entryNo)[0]->memo);
    }

    // ---- /viewjournals --------------------------------------------------------------------------

    public function test_the_register_shows_one_row_per_entry_with_totals_and_filters(): void
    {
        $three = $this->create([['A', 100, null], ['B', 50, null], ['C', null, 150]], ['memo' => $this->tag.' rent accrual']);
        $two = $this->create([['D', 40, null], ['P', null, 40]], ['date' => '20/06/2026', 'memo' => $this->tag.' party settlement']);
        $other = $this->create([['A', 7, null], ['B', null, 7]], ['date' => '15/05/2026', 'memo' => $this->tag.' May']);
        $secondRow = (int) $this->rows($three)[1]->id;

        $june = '/viewjournals?fromdate=01/06/2026&todate=30/06/2026&q='.$this->tag;
        $html = $this->get($june)->assertOk()->assertSee('View Journals')->assertSee('Enter Journal')->getContent();
        $this->assertSame(1, substr_count($html, 'href="'.url('/viewjournal?id='.$three).'" class="btn btn-primary btnviewviewjournal"'));
        $this->assertSame(1, substr_count($html, 'href="'.url('/viewjournal?id='.$two).'" class="btn btn-primary btnviewviewjournal"'));
        $this->assertStringNotContainsString('viewjournal?id='.$secondRow.'"', $html, 'no row of its own for the second row of an entry');
        $this->assertStringNotContainsString('viewjournal?id='.$other.'"', $html, 'May is outside the period');
        $this->assertStringContainsString('3 account postings', $html);
        $this->assertSame(['2', '190.00', '190.00', '0.00'], [$this->statValue($html, 'entries'), $this->statValue($html, 'total-debits'),
            $this->statValue($html, 'total-credits'), $this->statValue($html, 'difference')]);
        // the edit / delete / audit actions use the entry key
        $this->assertStringContainsString('href="'.url('/editjournal?id='.$three).'"', $html);
        $this->assertStringContainsString('id="'.$three.'" data-summary="Journal #'.$three, $html);
        $this->assertStringContainsString(url('/journalaudit?journal='.$three), $html);

        // search by memo, by Journal #, by account name; account filter
        $this->assertStringNotContainsString('viewjournal?id='.$two.'"', $this->get($june.' rent')->getContent());
        $byNo = $this->get('/viewjournals?fromdate=&todate=&q=%23'.$two)->getContent();
        $this->assertStringContainsString('viewjournal?id='.$two.'"', $byNo);
        $this->assertStringNotContainsString('viewjournal?id='.$three.'"', $byNo);
        $byName = $this->get('/viewjournals?fromdate=&todate=&q='.urlencode($this->tag.' Party'))->getContent();
        $this->assertSame([true, false], [str_contains($byName, 'viewjournal?id='.$two.'"'), str_contains($byName, 'viewjournal?id='.$three.'"')]);
        $byAccount = $this->get('/viewjournals?fromdate=&todate=&account='.$this->acc['B'])->getContent();
        $this->assertSame([true, false, true], [str_contains($byAccount, 'viewjournal?id='.$three.'"'), str_contains($byAccount, 'viewjournal?id='.$two.'"'), str_contains($byAccount, 'viewjournal?id='.$other.'"')]);

        // the account filter lists the accounts used in the period
        $this->assertStringContainsString('<option value="P-'.$this->party.'"', $html);

        // default = this month: June 2026 entries are not in it; Reset (empty dates) shows every date
        $default = $this->get('/viewjournals?q='.$this->tag)->getContent();
        $this->assertSame('0', $this->statValue($default, 'entries'));
        $this->assertStringNotContainsString('btnviewviewjournal"', $default, 'no rows: DataTables shows its empty message');
        $all = $this->get('/viewjournals?fromdate=&todate=&q='.$this->tag)->getContent();
        $this->assertSame('3', $this->statValue($all, 'entries'));
    }

    public function test_the_register_totals_are_in_the_base_currency(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'GJU', 'exchange_rate' => 3.5]);
        $this->create([['A', 100, null], ['C', null, 100]], ['currency' => $usd, 'exchangerate' => 3.5]);

        $html = $this->get('/viewjournals?fromdate=&todate=&q='.$this->tag)->getContent();
        $this->assertSame('350.00', $this->statValue($html, 'total-debits'));
        $this->assertStringContainsString('100.00 <b>GJU</b><br>350.00 <b>', $html);
    }

    // ---- /viewjournal ---------------------------------------------------------------------------

    public function test_any_row_id_shows_the_whole_entry(): void
    {
        $entryNo = $this->create([['A', 100, null], ['B', 50, null], ['C', null, 150]]);
        $second = (int) $this->rows($entryNo)[1]->id;

        $html = $this->get('/viewjournal?id='.$second)->assertOk()
            ->assertSee('id="journalnumber" value="'.$entryNo.'"', false)
            ->assertSee($this->tag.' Account A')->assertSee($this->tag.' Account B')->assertSee($this->tag.' Account C')
            ->getContent();
        $this->assertStringContainsString('href="'.url('/accountstatement?id='.$this->acc['A']).'"', $html);
        $this->assertStringContainsString('data-total="debit">150.00 <b>', $html);
        $this->assertStringContainsString('data-total="credit">150.00 <b>', $html);
        $this->assertStringContainsString('href="'.url('/editjournal?id='.$entryNo).'"', $html);

        $this->get('/viewjournal?id=99999999')->assertOk()->assertSee('Journal not found');
    }

    public function test_a_party_line_links_to_the_party_statement_and_a_foreign_entry_shows_the_home_total(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'GJU', 'exchange_rate' => 3.5]);
        $entryNo = $this->create([['P', 20, null], ['A', null, 20]], ['currency' => $usd, 'exchangerate' => 3.5]);

        $this->get('/viewjournal?id='.$entryNo)->assertOk()
            ->assertSee('href="'.url('/partystatement?id='.$this->party).'"', false)
            ->assertSee('Home-currency total: 70.00');
    }
}
