<?php

namespace Tests\Feature;

use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\Journals\Pages\EditJournal;
use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Filament\Resources\Journals\Widgets\JournalStats;
use App\Models\Journal;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use App\Support\Legacy;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * General journal lines, phase 2b: the panel's Journals resource (/admin/journals) as a QuickBooks-style
 * multi-line General Journal — the lines form (create / edit through JournalEntryService), one list row
 * per entry with its filters and totals widget, and the view of a whole entry.
 * Runs against the MySQL dev database inside a rolled-back transaction:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentGeneralJournalTest.php
 */
class FilamentGeneralJournalTest extends TestCase
{
    use InsertsLegacyRows;

    private JournalEntryService $service;

    private User $admin;

    private int $branch;

    /** account ids A..E (currency 1, the first branch) */
    private array $acc = [];

    private int $party;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'amount_accuracy' => 2]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->service = app(JournalEntryService::class);
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $this->acc[$name] = $this->row('tbl_account', ['name' => 'FGJ Account '.$name, 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        }
        $this->party = $this->row('tbl_party', ['party_name' => 'FGJ Party', 'currency' => 1, 'branch' => $this->branch]);
        // the list opens on this month
        $this->today = date('Y-m-d');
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

    private function line(string $name, float|string|null $debit, float|string|null $credit = null): array
    {
        return ['account' => $this->key($name), 'debit' => $debit, 'credit' => $credit];
    }

    /** Dr A 100, Dr B 50 / Cr C 150 posted by the service: two rows (C->A 100, C->B 50). */
    private function threeLineEntry(string $memo = 'FGJ three lines'): int
    {
        return $this->service->create(
            ['date' => $this->today, 'branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'memo' => $memo],
            [$this->line('A', 100), $this->line('B', 50), $this->line('C', null, 150)],
            (int) $this->admin->userid,
        );
    }

    private function rowsOf(int $entryNo): array
    {
        return DB::table('tbl_journal')->where('entry_no', $entryNo)->orderBy('id')->get()->all();
    }

    /** The page's form button (Save), in the form-actions component. */
    private function formAction(string $name): TestAction
    {
        return TestAction::make($name)->schemaComponent('form-actions', 'content');
    }

    private function createPage()
    {
        Repeater::fake();

        return Livewire::withQueryParams(['branch' => $this->branch])->test(CreateJournal::class);
    }

    // ---- create ---------------------------------------------------------------------------------

    public function test_a_three_line_entry_is_posted_from_the_form(): void
    {
        $this->createPage()
            ->assertSet('data.branch', $this->branch)
            ->assertCount('data.lines', 2)
            ->fillForm([
                'date' => $this->today,
                'currency' => 1,
                'memo' => 'Panel three lines',
                'lines' => [
                    ['account' => $this->key('A'), 'debit' => null, 'credit' => null],
                    ['account' => $this->key('B'), 'debit' => 50, 'credit' => null],
                    ['account' => $this->key('P'), 'debit' => null, 'credit' => 150],
                ],
            ])
            // a credit typed first, then the debit of the same line: the credit clears (one side per line)
            ->set('data.lines.0.credit', 30)
            ->set('data.lines.0.debit', 100)
            ->assertSet('data.lines.0.credit', null)
            ->assertSee('Balanced')
            ->assertActionEnabled($this->formAction('create'))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(JournalResource::getUrl('index'));

        $entryNo = (int) DB::table('tbl_journal')->where('memo', 'Panel three lines')->min('id');
        $this->assertGreaterThan(0, $entryNo);
        $rows = $this->rowsOf($entryNo);
        $this->assertCount(2, $rows);
        $this->assertSame([[$this->party, 1, $this->acc['A'], 0, 100.0], [$this->party, 1, $this->acc['B'], 0, 50.0]],
            array_map(fn ($r) => [(int) $r->from_account, (int) $r->from_party, (int) $r->to_account, (int) $r->to_party, (float) $r->amount], $rows));
        $this->assertSame($this->branch, (int) $rows[0]->branch);
        $this->assertSame(1, DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->where('action', 'Added')->count());
    }

    public function test_an_unbalanced_entry_is_refused_with_an_error(): void
    {
        $before = DB::table('tbl_journal')->count();

        $this->createPage()
            ->fillForm([
                'date' => $this->today,
                'currency' => 1,
                'memo' => 'Panel unbalanced',
                'lines' => [
                    ['account' => $this->key('A'), 'debit' => 100, 'credit' => null],
                    ['account' => $this->key('B'), 'debit' => null, 'credit' => 90],
                ],
            ])
            ->assertSee('Difference 10.00')
            ->assertActionDisabled($this->formAction('create'))
            ->call('create')
            ->assertHasErrors(['data.lines'])
            ->assertNotified('Not saved !')
            ->assertNoRedirect();

        $this->assertSame($before, DB::table('tbl_journal')->count());
    }

    public function test_a_line_error_lands_on_its_row(): void
    {
        $this->createPage()
            ->fillForm([
                'date' => $this->today,
                'currency' => 1,
                'lines' => [
                    ['account' => $this->key('A'), 'debit' => 100, 'credit' => null],
                    ['account' => null, 'debit' => null, 'credit' => 100],
                ],
            ])
            ->call('create')
            ->assertHasErrors(['data.lines.1.account']);
    }

    public function test_a_closed_period_asks_for_the_closing_date_password(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'journal-secret');

        $page = $this->createPage()
            ->fillForm([
                'date' => '2025-06-01',
                'currency' => 1,
                'memo' => 'Panel closed period',
                'lines' => [$this->line('A', 75), $this->line('B', null, 75)],
            ])
            ->call('create')
            ->assertActionMounted('closingPassword');
        $this->assertFalse(DB::table('tbl_journal')->where('memo', 'Panel closed period')->exists());

        $page->fillForm(['closing_password' => 'journal-secret'])->callMountedAction();
        $this->assertTrue(DB::table('tbl_journal')->where('memo', 'Panel closed period')->exists());
    }

    // ---- edit -----------------------------------------------------------------------------------

    public function test_edit_grows_and_shrinks_the_entry_and_keeps_the_journal_number(): void
    {
        $entryNo = $this->threeLineEntry();
        Repeater::fake();

        $page = Livewire::test(EditJournal::class, ['record' => $entryNo])
            ->assertSet('data.memo', 'FGJ three lines')
            ->assertCount('data.lines', 3)
            ->assertSet('data.lines.0.account', $this->key('A'))
            ->assertSet('data.lines.2.credit', '150.00')
            ->assertSet('editToken', EditGuard::token('journal', $entryNo));

        // grow: Dr A 70, Dr B 30, Dr C 50 / Cr D 80, Cr E 70 -> 4 rows
        $page->fillForm([
            'memo' => 'FGJ grown',
            'lines' => [
                $this->line('A', 70), $this->line('B', 30), $this->line('C', 50),
                $this->line('D', null, 80), $this->line('E', null, 70),
            ],
        ])->call('save')->assertHasNoFormErrors();

        $rows = $this->rowsOf($entryNo);
        $this->assertCount(4, $rows);
        $this->assertSame($entryNo, (int) $rows[0]->id);
        $this->assertSame('FGJ grown', $rows[0]->memo);
        $this->assertSame(150.0, array_sum(array_map(fn ($r) => (float) $r->amount, $rows)));

        // shrink back to two lines -> one row, the Journal # stays
        Livewire::test(EditJournal::class, ['record' => $entryNo])
            ->fillForm(['lines' => [$this->line('A', 20), $this->line('E', null, 20)]])
            ->call('save')
            ->assertHasNoFormErrors();
        $rows = $this->rowsOf($entryNo);
        $this->assertCount(1, $rows);
        $this->assertSame([$entryNo, $this->acc['E'], $this->acc['A'], 20.0],
            [(int) $rows[0]->id, (int) $rows[0]->from_account, (int) $rows[0]->to_account, (float) $rows[0]->amount]);
    }

    public function test_edit_refuses_an_unbalanced_save_and_opens_from_any_row(): void
    {
        $entryNo = $this->threeLineEntry();
        $second = (int) $this->rowsOf($entryNo)[1]->id;
        Repeater::fake();

        $page = Livewire::test(EditJournal::class, ['record' => $second])
            ->assertSet('data.memo', 'FGJ three lines')
            ->assertCount('data.lines', 3);
        $this->assertSame($entryNo, (int) $page->instance()->getRecord()->getKey());

        $page->set('data.lines.0.debit', 999)
            ->assertActionDisabled($this->formAction('save'))
            ->call('save')
            ->assertHasErrors(['data.lines'])
            ->assertNotified('Not saved !');
        $this->assertSame(100.0, (float) $this->rowsOf($entryNo)[0]->amount);
    }

    public function test_edit_is_refused_when_the_entry_changed_since_it_was_opened(): void
    {
        $entryNo = $this->threeLineEntry();
        Repeater::fake();

        $page = Livewire::test(EditJournal::class, ['record' => $entryNo]);
        // someone else saves the entry meanwhile
        DB::table('tbl_journal')->where('entry_no', $entryNo)->update(['memo' => 'changed elsewhere']);

        $page->fillForm(['memo' => 'mine'])->call('save')->assertNotified('Not saved !');
        $this->assertSame('changed elsewhere', $this->rowsOf($entryNo)[0]->memo);
    }

    // ---- list, widget, view ---------------------------------------------------------------------

    public function test_the_list_shows_one_row_per_entry_and_filters_by_account(): void
    {
        $entryNo = $this->threeLineEntry();
        $second = (int) $this->rowsOf($entryNo)[1]->id;
        $legacy = $this->row('tbl_journal', ['date' => $this->today, 'from_account' => $this->acc['D'], 'to_account' => $this->acc['E'],
            'from_party' => 0, 'to_party' => 0, 'currency' => 1, 'exchangerate' => 1, 'amount' => 25, 'memo' => 'FGJ legacy row',
            'branch' => $this->branch, 'creator' => $this->admin->userid]);

        Livewire::test(ListJournals::class)
            ->assertCanSeeTableRecords([Journal::findOrFail($entryNo), Journal::findOrFail($legacy)])
            ->assertCanNotSeeTableRecords([Journal::findOrFail($second)])
            ->assertSee('3 account postings')
            ->assertSee('2 account postings')
            ->assertSee('150.00')
            // B is a line of the three-line entry only (on its second row)
            ->filterTable('account', ['value' => $this->key('B')])
            ->assertCanSeeTableRecords([Journal::findOrFail($entryNo)])
            ->assertCanNotSeeTableRecords([Journal::findOrFail($legacy)])
            ->resetTableFilters()
            // search by an account name of a later row, then by Journal #
            ->searchTable('FGJ Account B')
            ->assertCanSeeTableRecords([Journal::findOrFail($entryNo)])
            ->assertCanNotSeeTableRecords([Journal::findOrFail($legacy)])
            ->searchTable('#'.$legacy)
            ->assertCanSeeTableRecords([Journal::findOrFail($legacy)])
            ->assertCanNotSeeTableRecords([Journal::findOrFail($entryNo)])
            ->searchTable(null)
            // last year is outside this month
            ->filterTable('date_range', ['from' => '2001-01-01', 'until' => '2001-12-31'])
            ->assertCanNotSeeTableRecords([Journal::findOrFail($entryNo), Journal::findOrFail($legacy)]);
    }

    public function test_the_widget_totals_the_listed_entries_in_the_base_currency(): void
    {
        $this->threeLineEntry();

        $from = date('Y-m-01');
        $until = date('Y-m-t');
        $month = fn () => branch_scope(DB::table('tbl_journal')->whereBetween('date', [$from, $until]), 'branch', Legacy::sessionBranch());
        $base = (float) $month()->selectRaw('SUM(amount * COALESCE(NULLIF(exchangerate, 0), 1)) AS t')->value('t');
        $entries = $month()->whereRaw('COALESCE(entry_no, id) = id')->count();

        Livewire::test(JournalStats::class, ['tableFilters' => ['date_range' => ['from' => $from, 'until' => $until]]])
            ->assertSee('Entries')
            ->assertSee(number_format($entries))
            ->assertSee('Total debits')
            ->assertSee(number_format($base, 2))
            ->assertSee('Difference');
    }

    public function test_the_view_of_a_later_row_shows_the_whole_entry(): void
    {
        $entryNo = $this->threeLineEntry();
        $second = (int) $this->rowsOf($entryNo)[1]->id;

        $page = Livewire::test(ViewJournal::class, ['record' => $second])
            ->assertSee('View Journal #'.$entryNo)
            ->assertSee('FGJ Account A')
            ->assertSee('FGJ Account B')
            ->assertSee('FGJ Account C')
            ->assertSee('150.00')
            ->assertSee('Balanced')
            ->assertSee('reports/account-statement?account='.$this->acc['C'], false)
            ->assertActionVisible('edit')
            ->assertActionVisible('delete')
            ->assertActionHidden('corporateTax');
        $this->assertSame($entryNo, (int) $page->instance()->getRecord()->getKey());
    }

    public function test_deleting_from_the_view_removes_the_whole_entry(): void
    {
        $entryNo = $this->threeLineEntry();

        Livewire::test(ViewJournal::class, ['record' => $entryNo])
            ->callAction('delete', data: ['void_reason' => 'Entered twice'])
            ->assertNotified('Journal deleted')
            ->assertRedirect(JournalResource::getUrl('index'));
        $this->assertSame([], $this->rowsOf($entryNo));
    }
}
