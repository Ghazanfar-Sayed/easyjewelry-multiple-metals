<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\EditJournal;
use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Models\Account;
use App\Models\Journal;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Corporate Tax provision journal (tbl_corporate_tax.journal_id) is changed or removed only by
 * CorporateTaxService::post(): the classic editjournal page and ajaxdelete 37, the panel's Journals
 * resource (Edit / Delete, the Edit URL) and LegacyDeleter refuse it; its two accounts cannot be
 * deleted. FY 2041 (Jan–Dec): 500,000 of other income journaled into a bank → a CT due of 11,250.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/CorporateTaxJournalLockTest.php
 */
class CorporateTaxJournalLockTest extends TestCase
{
    use InsertsLegacyRows;

    private const YEAR = 2041;

    private User $admin;

    private int $branch;

    private int $income;

    private int $bank;

    private CorporateTaxService $service;

    /** the provision journal of FY 2041 */
    private int $locked;

    /** an ordinary journal */
    private int $ordinary;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['ct_year_start_month' => 1]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->income = $this->row('tbl_account', ['name' => 'CT Lock Income', 'type' => 4, 'currency' => 1, 'branch' => $this->branch]);
        $this->bank = $this->row('tbl_account', ['name' => 'CT Lock Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->ordinary = $this->journal(500000, '2041-06-30');

        $this->service = new CorporateTaxService;
        $this->locked = (int) $this->service->post(self::YEAR, (int) $this->admin->userid)['journal_id'];
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    /** A base-currency journal: the income account credited, the bank debited. */
    private function journal(float $amount, string $date): int
    {
        return $this->row('tbl_journal', ['date' => $date, 'from_account' => $this->income, 'to_account' => $this->bank, 'from_party' => 0, 'to_party' => 0,
            'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'memo' => 'CT lock test', 'branch' => $this->branch, 'creator' => $this->admin->userid]);
    }

    private function snapshot(int $id): ?array
    {
        $row = DB::table('tbl_journal')->where('id', $id)->first(['date', 'from_account', 'to_account', 'amount', 'memo', 'editor']);

        return $row ? (array) $row : null;
    }

    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_helper_knows_the_provision_journal(): void
    {
        $this->assertNotSame(0, $this->locked);
        $this->assertSame(self::YEAR, CorporateTaxService::lockedJournal($this->locked));
        $this->assertSame(self::YEAR, CorporateTaxService::lockedJournal((string) $this->locked));
        $this->assertNull(CorporateTaxService::lockedJournal($this->ordinary));
        $this->assertNull(CorporateTaxService::lockedJournal(0));

        $expense = $this->service->accountId(CorporateTaxService::EXPENSE_ACCOUNT, CorporateTaxService::EXPENSE_TYPE);
        $payable = $this->service->accountId(CorporateTaxService::PAYABLE_ACCOUNT, CorporateTaxService::PAYABLE_TYPE);
        $this->assertSame(self::YEAR, CorporateTaxService::lockedAccount($expense));
        $this->assertSame(self::YEAR, CorporateTaxService::lockedAccount($payable));
        $this->assertNull(CorporateTaxService::lockedAccount($this->bank));
    }

    public function test_the_classic_edit_and_delete_are_refused(): void
    {
        $before = $this->snapshot($this->locked);
        $message = CorporateTaxService::lockMessage(self::YEAR);

        // the list (every date: the register opens on this month): no edit / delete buttons for the provision, a badge instead
        $this->get('/viewjournals?fromdate=&todate=')->assertOk()
            ->assertSee('Locked: Corporate Tax FY '.self::YEAR)
            ->assertDontSee(url('/editjournal?id='.$this->locked).'"', false)
            ->assertSee(url('/editjournal?id='.$this->ordinary).'"', false)
            ->assertDontSee('id="'.$this->locked.'" data-summary=', false)
            ->assertSee('id="'.$this->ordinary.'" data-summary=', false);

        // the view page: the badge, no Edit / Delete
        $this->get('/viewjournal?id='.$this->locked)->assertOk()
            ->assertSee('Locked: Corporate Tax FY '.self::YEAR)
            ->assertDontSee(url('/editjournal?id='.$this->locked).'"', false)
            ->assertDontSee('class="btn btn-danger btn-flat btndeleteviewjournal"', false);

        // the edit page, opened and posted directly
        $this->get('/editjournal?id='.$this->locked)->assertRedirect('/viewjournals')
            ->assertSessionHas('swal', fn ($swal) => $swal['text'] === $message && $swal['url'] === url('/corporatetax?year='.self::YEAR));
        $this->post('/editjournal?id='.$this->locked, ['saveeditjournal' => 1, 'date' => '01/01/2041', 'from_account' => $this->income,
            'to_account' => $this->bank, 'currency' => 1, 'exchangerateeditjournal' => 1, 'memo' => 'hacked', 'amount' => 1])
            ->assertRedirect('/viewjournals')->assertSessionHas('swal');
        $this->assertSame($before, $this->snapshot($this->locked));

        // ajaxdelete type 37
        $this->post('/ajax/ajaxdelete', ['id' => $this->locked, 'type' => 37])->assertStatus(409)
            ->assertJson(['conflict' => true, 'message' => $message, 'url' => url('/corporatetax?year='.self::YEAR)]);
        $this->assertSame($before, $this->snapshot($this->locked));
    }

    public function test_the_ordinary_journal_can_still_be_edited_and_deleted_in_classic(): void
    {
        $this->get('/editjournal?id='.$this->ordinary)->assertOk();
        $this->post('/editjournal?id='.$this->ordinary, ['saveeditjournal' => 1, 'date' => '30/06/2041', 'from_account' => $this->income,
            'to_account' => $this->bank, 'currency' => 1, 'exchangerateeditjournal' => 1, 'memo' => 'Edited memo', 'amount' => 400000])
            ->assertRedirect('/viewjournals');
        $this->assertSame(['Edited memo', 400000.0], [$this->snapshot($this->ordinary)['memo'], (float) $this->snapshot($this->ordinary)['amount']]);

        $this->post('/ajax/ajaxdelete', ['id' => $this->ordinary, 'type' => 37, 'void_reason' => 'Entered twice'])->assertOk();
        $this->assertNull($this->snapshot($this->ordinary));
    }

    public function test_the_panel_hides_edit_and_delete(): void
    {
        $this->panel();
        Livewire::test(ListJournals::class)
            // the list opens on this month: show every date (FY 2041)
            ->filterTable('date_range', ['from' => null, 'until' => null])
            ->assertCanSeeTableRecords([Journal::findOrFail($this->locked), Journal::findOrFail($this->ordinary)])
            ->assertSee('Locked: Corporate Tax FY '.self::YEAR)
            ->assertTableActionHidden('edit', $this->locked)
            ->assertTableActionHidden('delete', $this->locked)
            ->assertTableActionVisible('view', $this->locked)
            ->assertTableActionVisible('edit', $this->ordinary)
            ->assertTableActionVisible('delete', $this->ordinary);

        Livewire::test(ViewJournal::class, ['record' => $this->locked])
            ->assertActionHidden('edit')
            ->assertActionVisible('corporateTax');
        Livewire::test(ViewJournal::class, ['record' => $this->ordinary])
            ->assertActionVisible('edit')
            ->assertActionHidden('corporateTax');
    }

    public function test_the_panel_edit_url_is_refused(): void
    {
        $before = $this->snapshot($this->locked);
        $this->panel();

        Livewire::test(EditJournal::class, ['record' => $this->locked])
            ->assertRedirect(JournalResource::getUrl('index'))
            ->assertNotified('Locked journal');
        $this->assertSame($before, $this->snapshot($this->locked));

        // the ordinary journal opens and saves
        Livewire::test(EditJournal::class, ['record' => $this->ordinary])
            ->assertNoRedirect()
            ->fillForm(['memo' => 'Panel edit'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Panel edit', $this->snapshot($this->ordinary)['memo']);
    }

    public function test_the_panel_delete_is_refused_for_the_provision_only(): void
    {
        $before = $this->snapshot($this->locked);
        $this->panel();

        // the action is hidden; LegacyDeleter (every panel delete) refuses it too
        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::JOURNAL, $this->locked, (int) $this->admin->userid);
            $this->fail('The provision journal was deleted.');
        } catch (Halt) {
            $this->assertSame($before, $this->snapshot($this->locked));
        }

        Livewire::test(ListJournals::class)
            ->filterTable('date_range', ['from' => null, 'until' => null])
            ->callTableAction('delete', $this->ordinary, data: ['void_reason' => 'Entered twice'])
            ->assertNotified('Journal deleted');
        $this->assertNull($this->snapshot($this->ordinary));
        $this->assertSame($before, $this->snapshot($this->locked));
    }

    public function test_re_posting_and_posting_zero_still_work(): void
    {
        $result = $this->service->post(self::YEAR, (int) $this->admin->userid, ['addbacks' => [['description' => 'Fines', 'amount' => 100000]]]);
        $this->assertSame(['updated', $this->locked], [$result['action'], $result['journal_id']]);
        $this->assertSame(20250.0, (float) $this->snapshot($this->locked)['amount']);
        $this->assertSame(self::YEAR, CorporateTaxService::lockedJournal($this->locked));

        $result = $this->service->post(self::YEAR, (int) $this->admin->userid, ['deductions' => [['description' => 'Exempt income', 'amount' => 500000]]]);
        $this->assertSame(['deleted', null], [$result['action'], $result['journal_id']]);
        $this->assertNull($this->snapshot($this->locked));
        // the lock goes with it, and a new posting is locked again
        $this->assertNull(CorporateTaxService::lockedJournal($this->locked));

        $result = $this->service->post(self::YEAR, (int) $this->admin->userid, []);
        $this->assertSame('created', $result['action']);
        $this->assertSame(self::YEAR, CorporateTaxService::lockedJournal($result['journal_id']));
    }

    public function test_the_two_accounts_cannot_be_deleted(): void
    {
        $expense = $this->service->accountId(CorporateTaxService::EXPENSE_ACCOUNT, CorporateTaxService::EXPENSE_TYPE);
        $payable = $this->service->accountId(CorporateTaxService::PAYABLE_ACCOUNT, CorporateTaxService::PAYABLE_TYPE);

        foreach ([$expense, $payable] as $account) {
            $this->post('/ajax/ajaxdelete', ['id' => $account, 'type' => 13])->assertStatus(409)->assertJson(['conflict' => true]);
            $this->assertTrue(DB::table('tbl_account')->where('id', $account)->exists());
        }

        $this->panel();
        Livewire::test(ListAccounts::class)
            ->assertTableActionDisabled('delete', Account::findOrFail($expense))
            ->assertTableActionDisabled('delete', Account::findOrFail($payable));

        // once the provision is gone (a nil CT due) they are ordinary accounts again
        $this->service->post(self::YEAR, (int) $this->admin->userid, ['deductions' => [['description' => 'Exempt income', 'amount' => 500000]]]);
        $this->assertNull(CorporateTaxService::lockedAccount($expense));
    }
}
