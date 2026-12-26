<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\JournalEntryException;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\JournalAuditService;
use App\Services\JournalEntryService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\VoidRegister;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * General journal lines (phase 1): JournalEntryService pairs balanced debit / credit lines into
 * tbl_journal rows linked by entry_no, validates, loads, creates, updates (reusing row ids) and
 * deletes whole entries under the CT lock / branch / closing-date guards, auditing once per entry.
 * Runs against the MySQL dev database inside a rolled-back transaction:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/JournalEntryServiceTest.php
 */
class JournalEntryServiceTest extends TestCase
{
    use InsertsLegacyRows;

    private JournalEntryService $service;

    private User $admin;

    private int $branch;

    /** account ids A..E (currency 1, the first branch) */
    private array $acc = [];

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        // no closing date unless a test sets one, amounts to 2 decimals
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'amount_accuracy' => 2]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->service = app(JournalEntryService::class);
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $this->acc[$name] = $this->row('tbl_account', ['name' => 'JE Test '.$name, 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        }
        $this->party = $this->row('tbl_party', ['party_name' => 'JE Test Party', 'currency' => 1, 'branch' => $this->branch]);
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

    private function header(array $overrides = []): array
    {
        return $overrides + ['date' => '15/06/2026', 'branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'JE test'];
    }

    private function dr(string $name, float|string $amount): array
    {
        return ['account' => $this->key($name), 'debit' => $amount, 'credit' => null];
    }

    private function cr(string $name, float|string $amount): array
    {
        return ['account' => $this->key($name), 'debit' => '', 'credit' => $amount];
    }

    /** 'A'..'E' = an account id, 'P' = the party ("P-<id>"). */
    private function key(string $name): string
    {
        return $name === 'P' ? 'P-'.$this->party : (string) $this->acc[$name];
    }

    /** pair() rows with account letters instead of ids: [['D', 'A', 70.0], ...] (from, to, amount). */
    private function named(array $rows): array
    {
        $names = array_flip(array_map('strval', $this->acc)) + ['P-'.$this->party => 'P'];

        return array_map(fn ($r) => [$names[$r['from']], $names[$r['to']], $r['amount']], $rows);
    }

    private function rows(int $entryNo): array
    {
        return DB::table('tbl_journal')->where('entry_no', $entryNo)->orderBy('id')->get()->all();
    }

    private function audits(int $entryNo): array
    {
        return DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->orderBy('id')->get()->all();
    }

    private function threeVersusTwo(): array
    {
        // interleaved on purpose: the debit and the credit lines are each walked in their own order
        return [$this->dr('A', 70), $this->cr('D', 80), $this->dr('B', 30), $this->cr('E', 70), $this->dr('C', 50)];
    }

    // ---- pair() ---------------------------------------------------------------------------------

    public function test_one_debit_one_credit_is_one_legacy_shaped_row(): void
    {
        $this->assertSame([['B', 'A', 100.0]], $this->named($this->service->pair([$this->dr('A', 100), $this->cr('B', 100)])));
    }

    public function test_two_debits_against_one_credit(): void
    {
        $this->assertSame([['C', 'A', 100.0], ['C', 'B', 50.0]],
            $this->named($this->service->pair([$this->dr('A', 100), $this->dr('B', 50), $this->cr('C', 150)])));
    }

    public function test_three_debits_against_two_credits_with_interleaved_amounts(): void
    {
        $rows = $this->service->pair($this->threeVersusTwo());

        $this->assertSame([['D', 'A', 70.0], ['D', 'B', 10.0], ['E', 'B', 20.0], ['E', 'C', 50.0]], $this->named($rows));
        $this->assertLessThanOrEqual(5 - 1, count($rows));
    }

    public function test_amounts_round_to_the_amount_accuracy(): void
    {
        $rows = $this->service->pair([$this->dr('A', '33.333'), $this->dr('B', '66.667'), $this->cr('C', '1,00.00'), $this->cr('D', 0)]);

        $this->assertSame([['C', 'A', 33.33], ['C', 'B', 66.67]], $this->named($rows));
        // blank lines (no account, no amount) are ignored
        $this->assertSame([['B', 'A', 10.0]], $this->named($this->service->pair([['account' => '', 'debit' => '', 'credit' => ''], $this->dr('A', 10), $this->cr('B', 10)])));
    }

    public function test_pair_refuses_unbalanced_lines(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->pair([$this->dr('A', 100), $this->cr('B', 90)]);
    }

    // ---- validate() -----------------------------------------------------------------------------

    public static function refusals(): array
    {
        return [
            'unbalanced' => [fn ($t) => [$t->dr('A', 100), $t->cr('B', 99.99)], [], 'lines'],
            'one line only' => [fn ($t) => [$t->dr('A', 100)], [], 'lines'],
            'debit and credit on one line' => [fn ($t) => [['account' => $t->key('A'), 'debit' => 50, 'credit' => 50], $t->cr('B', 50)], [], 'lines.0'],
            'amount without account' => [fn ($t) => [$t->dr('A', 100), ['account' => '', 'debit' => '', 'credit' => 100]], [], 'lines.1'],
            'account without amount' => [fn ($t) => [$t->dr('A', 100), $t->cr('B', 100), ['account' => $t->key('C'), 'debit' => '', 'credit' => '']], [], 'lines.2'],
            'negative amount' => [fn ($t) => [$t->dr('A', -100), $t->cr('B', -100)], [], 'lines.0'],
            'same account on both sides' => [fn ($t) => [$t->dr('A', 100), $t->cr('A', 60), $t->cr('B', 40)], [], 'lines'],
            'same party on both sides' => [fn ($t) => [$t->dr('P', 100), $t->cr('P', 100)], [], 'lines'],
            'zero total' => [fn ($t) => [$t->dr('A', 0), $t->cr('B', 0)], [], 'lines'],
            'unknown account' => [fn ($t) => [['account' => '999999999', 'debit' => 10, 'credit' => ''], $t->cr('B', 10)], [], 'lines.0'],
            'no date' => [fn ($t) => [$t->dr('A', 10), $t->cr('B', 10)], ['date' => ''], 'date'],
            'no currency' => [fn ($t) => [$t->dr('A', 10), $t->cr('B', 10)], ['currency' => 0], 'currency'],
            'no branch' => [fn ($t) => [$t->dr('A', 10), $t->cr('B', 10)], ['branch' => 0], 'branch'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_validation_refuses(callable $lines, array $header, string $errorKey): void
    {
        $lines = $lines($this);
        $errors = $this->service->errors($this->header($header), $lines);
        $this->assertArrayHasKey($errorKey, $errors, json_encode($errors));

        $count = DB::table('tbl_journal')->count();
        try {
            $this->service->create($this->header($header), $lines, (int) $this->admin->userid);
            $this->fail('An invalid journal was saved.');
        } catch (JournalEntryException $e) {
            $this->assertSame($errors, $e->errors);
            $this->assertNotSame('', $e->getMessage());
        }
        $this->assertSame($count, DB::table('tbl_journal')->count());
    }

    public function test_a_valid_entry_has_no_errors(): void
    {
        $this->assertSame([], $this->service->errors($this->header(), [...$this->threeVersusTwo(), ['account' => '', 'debit' => '', 'credit' => '']]));
        $this->assertSame([], $this->service->errors($this->header(), [$this->dr('P', 10), $this->cr('A', 10)]));
    }

    // ---- create / load ----------------------------------------------------------------------------

    public function test_create_sets_entry_no_on_every_row_and_audits_once(): void
    {
        $entryNo = $this->service->create($this->header(), $this->threeVersusTwo(), (int) $this->admin->userid);

        $rows = $this->rows($entryNo);
        $this->assertCount(4, $rows);
        $this->assertSame($entryNo, (int) $rows[0]->id);
        foreach ($rows as $row) {
            $this->assertSame($entryNo, (int) $row->entry_no);
            $this->assertSame(['2026-06-15', $this->branch, 1, 'JE test', (int) $this->admin->userid],
                [(string) $row->date, (int) $row->branch, (int) $row->currency, (string) $row->memo, (int) $row->creator]);
        }

        // a one-row entry carries its entry_no too
        $single = $this->service->create($this->header(), [$this->dr('A', 5), $this->cr('B', 5)], (int) $this->admin->userid);
        $this->assertSame($single, (int) DB::table('tbl_journal')->where('id', $single)->value('entry_no'));

        $audits = $this->audits($entryNo);
        $this->assertCount(1, $audits);
        $this->assertSame(['Added', 150.0], [$audits[0]->action, (float) $audits[0]->total]);
        $snapshot = json_decode($audits[0]->snapshot_json, true);
        $this->assertSame($entryNo, $snapshot['id']);
        $this->assertSame([['JE Test A', 70.0, 0.0], ['JE Test B', 30.0, 0.0], ['JE Test C', 50.0, 0.0], ['JE Test D', 0.0, 80.0], ['JE Test E', 0.0, 70.0]],
            array_map(fn ($l) => [$l['label'], (float) $l['debit'], (float) $l['credit']], $snapshot['lines']));
    }

    public function test_load_rebuilds_the_lines_from_any_row(): void
    {
        $entryNo = $this->service->create($this->header(['exchangerate' => 3.6725]), $this->threeVersusTwo(), (int) $this->admin->userid);
        $lastRow = (int) $this->rows($entryNo)[3]->id;

        $entry = $this->service->load($lastRow);
        $this->assertSame($entryNo, $entry['entry_no']);
        $this->assertFalse($entry['legacy']);
        $this->assertSame(array_map(fn ($r) => (int) $r->id, $this->rows($entryNo)), $entry['row_ids']);
        $this->assertSame([[$this->key('A'), 70.0, 0.0], [$this->key('B'), 30.0, 0.0], [$this->key('C'), 50.0, 0.0], [$this->key('D'), 0.0, 80.0], [$this->key('E'), 0.0, 70.0]],
            array_map(fn ($l) => [$l['account'], $l['debit'], $l['credit']], $entry['lines']));
        $this->assertSame('JE Test D', $entry['lines'][3]['label']);
        $this->assertSame([150.0, 150.0, 150.0], [$entry['total_debit'], $entry['total_credit'], $entry['total']]);
        $this->assertSame(round(150 * 3.6725, 2), $entry['base_total']);
        $this->assertSame(['2026-06-15', $this->branch, 1, 'JE test'], [$entry['date'], $entry['branch'], $entry['currency'], $entry['memo']]);
        $this->assertNull($entry['locked_year']);
        $this->assertNull($this->service->load(999999999));
    }

    // ---- update -----------------------------------------------------------------------------------

    public function test_update_reuses_row_ids_adds_and_removes_rows_and_keeps_entry_no(): void
    {
        $user = (int) $this->admin->userid;
        $entryNo = $this->service->create($this->header(), [$this->dr('A', 100), $this->dr('B', 50), $this->cr('C', 150)], $user);
        [$first, $second] = array_map(fn ($r) => (int) $r->id, $this->rows($entryNo));
        $createdAt = (string) $this->rows($entryNo)[0]->created_at;

        // 2 rows -> 4 rows: both ids reused, two rows added with the first row's creator / created_at
        $this->assertSame($entryNo, $this->service->update($second, $this->header(['memo' => 'Edited']), $this->threeVersusTwo(), $user));
        $rows = $this->rows($entryNo);
        $this->assertCount(4, $rows);
        $this->assertSame([$first, $second], [(int) $rows[0]->id, (int) $rows[1]->id]);
        $this->assertSame([['D', 'A', 70.0], ['D', 'B', 10.0], ['E', 'B', 20.0], ['E', 'C', 50.0]],
            $this->named(array_map(fn ($r) => ['from' => $this->service->sideValue($r->from_account, $r->from_party),
                'to' => $this->service->sideValue($r->to_account, $r->to_party), 'amount' => (float) $r->amount], $rows)));
        foreach ($rows as $row) {
            $this->assertSame([$entryNo, 'Edited', $user, $user, $createdAt], [(int) $row->entry_no, $row->memo, (int) $row->creator, (int) $row->editor, (string) $row->created_at]);
        }

        // 4 rows -> 1 row: the first id stays, the rest go
        $this->service->update($entryNo, $this->header(), [$this->dr('A', 10), $this->cr('B', 10)], $user);
        $this->assertSame([$first], array_map(fn ($r) => (int) $r->id, $this->rows($entryNo)));
        $this->assertSame(1, DB::table('tbl_journal')->whereIn('id', array_map(fn ($r) => (int) $r->id, $rows))->count());

        $audits = $this->audits($entryNo);
        $this->assertSame(['Added', 'Edited', 'Edited'], array_column($audits, 'action'));
        $this->assertCount(3, json_decode($audits[1]->previous_json, true)['lines']);
        $this->assertCount(5, json_decode($audits[1]->snapshot_json, true)['lines']);
        $this->assertStringContainsString('Line added', $audits[1]->summary);
        $this->assertStringNotContainsString('From:', $audits[1]->summary);
    }

    public function test_editing_a_legacy_row_gives_it_an_entry_no(): void
    {
        $legacy = $this->row('tbl_journal', ['date' => '2026-06-15', 'from_account' => $this->acc['B'], 'to_account' => $this->acc['A'], 'currency' => 1, 'exchangerate' => 1,
            'amount' => 100, 'memo' => 'legacy', 'branch' => $this->branch, 'creator' => $this->admin->userid, 'created_at' => '2026-06-15 10:00:00']);
        $this->assertNull(DB::table('tbl_journal')->where('id', $legacy)->value('entry_no'));

        $entry = $this->service->load($legacy);
        $this->assertTrue($entry['legacy']);
        $this->assertSame($legacy, $entry['entry_no']);
        $this->assertSame([[$this->key('A'), 100.0, 0.0], [$this->key('B'), 0.0, 100.0]], array_map(fn ($l) => [$l['account'], $l['debit'], $l['credit']], $entry['lines']));

        // the legacy snapshot audits fine (two lines)
        $this->assertCount(2, JournalAuditService::captureState($legacy)['lines']);

        $this->assertSame($legacy, $this->service->update($legacy, $this->header(), [$this->dr('A', 60), $this->dr('C', 40), $this->cr('B', 100)], (int) $this->admin->userid));
        $rows = $this->rows($legacy);
        $this->assertCount(2, $rows);
        $this->assertSame($legacy, (int) $rows[0]->id);
        $this->assertSame('2026-06-15 10:00:00', (string) $rows[1]->created_at);
        $this->assertFalse($this->service->load($legacy)['legacy']);
    }

    // ---- delete -----------------------------------------------------------------------------------

    public function test_delete_removes_every_row_of_the_entry(): void
    {
        $entryNo = $this->service->create($this->header(), $this->threeVersusTwo(), (int) $this->admin->userid);
        $ids = array_map(fn ($r) => (int) $r->id, $this->rows($entryNo));

        $this->service->delete($ids[2], (int) $this->admin->userid);
        $this->assertSame(0, DB::table('tbl_journal')->whereIn('id', $ids)->count());
        $audits = $this->audits($entryNo);
        $this->assertSame(['Added', 'Deleted'], array_column($audits, 'action'));
        $this->assertCount(5, json_decode($audits[1]->snapshot_json, true)['lines']);

        // the panel's delete (LegacyDeleter, ajaxdelete type 37) takes the whole entry too
        $other = $this->service->create($this->header(), $this->threeVersusTwo(), (int) $this->admin->userid);
        $otherIds = array_map(fn ($r) => (int) $r->id, $this->rows($other));
        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->delete(LegacyDeleter::JOURNAL, $otherIds[1], (int) $this->admin->userid);
        $this->assertSame(0, DB::table('tbl_journal')->whereIn('id', $otherIds)->count());

        // and so does the classic list's ajaxdelete type 37
        $third = $this->service->create($this->header(), $this->threeVersusTwo(), (int) $this->admin->userid);
        $thirdIds = array_map(fn ($r) => (int) $r->id, $this->rows($third));
        $this->withoutMiddleware(VerifyCsrfToken::class)->post('/ajax/ajaxdelete', ['id' => $thirdIds[3], 'type' => 37, 'void_reason' => 'Entered twice'])->assertOk();
        $this->assertSame(0, DB::table('tbl_journal')->whereIn('id', $thirdIds)->count());

        $this->expectException(JournalEntryException::class);
        $this->service->delete($ids[0], (int) $this->admin->userid);
    }

    // ---- guards -----------------------------------------------------------------------------------

    public function test_a_corporate_tax_locked_entry_is_refused(): void
    {
        $entryNo = $this->service->create($this->header(), [$this->dr('A', 100), $this->dr('B', 50), $this->cr('C', 150)], (int) $this->admin->userid);
        $second = (int) $this->rows($entryNo)[1]->id;
        $this->row('tbl_corporate_tax', ['year' => 2091, 'period_from' => '2091-01-01', 'period_to' => '2091-12-31', 'journal_id' => $second]);
        CorporateTaxService::forgetLocks();

        $this->assertSame(2091, $this->service->load($entryNo)['locked_year']);
        foreach ([
            fn () => $this->service->update($entryNo, $this->header(), [$this->dr('A', 1), $this->cr('B', 1)], (int) $this->admin->userid),
            fn () => $this->service->delete($entryNo, (int) $this->admin->userid),
        ] as $write) {
            try {
                $write();
                $this->fail('A Corporate Tax provision journal was changed.');
            } catch (JournalEntryException $e) {
                $this->assertSame(2091, $e->ctYear);
                $this->assertSame(CorporateTaxService::lockMessage(2091), $e->getMessage());
            }
        }
        $this->assertCount(2, $this->rows($entryNo));
    }

    public function test_another_branch_is_refused(): void
    {
        $other = $this->row('tbl_branch', ['name' => 'JE Test Branch']);
        $clerk = $this->row('tbl_user', ['username' => 'je_test_clerk', 'branch' => $other, 'role' => 2]);

        $this->expectException(JournalEntryException::class);
        $this->service->create($this->header(), [$this->dr('A', 10), $this->cr('B', 10)], $clerk);
    }

    public function test_a_closed_period_is_refused(): void
    {
        $entryNo = $this->service->create($this->header(['date' => '2025-06-01']), [$this->dr('A', 10), $this->cr('B', 10)], (int) $this->admin->userid);

        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => '12-31']);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        foreach ([
            fn () => $this->service->create($this->header(['date' => '2025-06-01']), [$this->dr('A', 10), $this->cr('B', 10)], (int) $this->admin->userid),
            // an open date does not let an entry of a closed period move out of it
            fn () => $this->service->update($entryNo, $this->header(['date' => '2026-06-15']), [$this->dr('A', 10), $this->cr('B', 10)], (int) $this->admin->userid),
            fn () => $this->service->delete($entryNo, (int) $this->admin->userid),
        ] as $write) {
            try {
                $write();
                $this->fail('A closed period was changed.');
            } catch (ClosedPeriodException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('2025-06-01', (string) $this->rows($entryNo)[0]->date);
    }

    // ---- what the reports see -----------------------------------------------------------------------

    public function test_statements_see_the_debits_and_credits_of_a_three_line_entry(): void
    {
        $before = ['A' => fetchaccountbal($this->acc['A'])[1], 'B' => fetchaccountbal($this->acc['B'])[1], 'P' => fetchpartbals([$this->party])[$this->party][2]];

        // Dr A 100 / Cr B 60 / Cr Party 40
        $this->service->create($this->header(), [$this->dr('A', 100), $this->cr('B', 60), $this->cr('P', 40)], (int) $this->admin->userid);

        $this->assertEqualsWithDelta($before['A'] + 100, fetchaccountbal($this->acc['A'])[1], 0.001);
        $this->assertEqualsWithDelta($before['B'] - 60, fetchaccountbal($this->acc['B'])[1], 0.001);
        $this->assertEqualsWithDelta($before['P'] - 40, fetchpartbals([$this->party])[$this->party][2], 0.001);
    }

    // ---- audit pages ------------------------------------------------------------------------------

    public function test_the_audit_pages_render_entry_lines(): void
    {
        $entryNo = $this->service->create($this->header(), $this->threeVersusTwo(), (int) $this->admin->userid);
        $this->service->update($entryNo, $this->header(), [$this->dr('A', 150), $this->cr('D', 80), $this->cr('E', 70)], (int) $this->admin->userid);
        $edited = DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->where('action', 'Edited')->value('id');

        $this->get('/journalaudit')->assertOk();
        $this->get('/journalauditdetail?id='.$edited)->assertOk()->assertSee('Lines')->assertSee('JE Test C')->assertSee('removed');
        $this->get('/admin/journal-audit/'.$edited)->assertOk()->assertSee('JE Test C');
    }
}
