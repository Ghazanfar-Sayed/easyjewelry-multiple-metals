<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ChequePayment;
use App\Support\ClosingDate;
use App\Support\EInvoiceReceivedUi;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use App\Support\SaveAndNew;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew, App\Filament\Support\SavesAndNew) on
 * Enter Cheque (/enterexpense, /enterexpense1, CreateExpense) and Enter Journal (/enterjournal, CreateJournal).
 * Runs against the MySQL dev database inside a rolled-back transaction:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/SaveAndNewExpenseJournalTest.php
 */
class SaveAndNewExpenseJournalTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $supplier;

    private int $bank;

    private int $expense;

    /** journal accounts A..C (currency 1, the branch) */
    private array $acc = [];

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'amount_accuracy' => 2]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        $this->refreshCaches();

        $this->tag = 'SNT'.random_int(100000, 999999);
        // a branch of its own: the panel's option lists are memoised per branch for the whole PHP process
        $this->branch = $this->row('tbl_branch', ['name' => $this->tag.' Branch']);
        $this->supplier = $this->row('tbl_party', ['party_name' => $this->tag.' Supplier', 'type' => 2, 'contact_number' => $this->tag, 'currency' => 1, 'branch' => $this->branch]);
        $this->bank = $this->row('tbl_account', ['name' => $this->tag.' Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->expense = $this->row('tbl_account', ['name' => $this->tag.' Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        foreach (['A', 'B', 'C'] as $name) {
            $this->acc[$name] = $this->row('tbl_account', ['name' => $this->tag.' Account '.$name, 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        ProviderFactory::swap(null);
        $this->refreshCaches();
        CorporateTaxService::forgetLocks();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    // ---- helpers --------------------------------------------------------------------------------

    private function chequePost(array $override = []): array
    {
        return $override + [
            'saveenterexpense' => 1, 'enterexpensebranch' => $this->branch, 'exchangerateenterexpense' => 1,
            'date' => date('d/m/Y'), 'taxtype' => 2, 'currency' => 1, 'payment_mode' => ChequePayment::BUY_AND_PAY,
            'expense_account' => $this->bank, 'party' => $this->supplier,
            'memo' => $this->tag.' cheque', 'subtotal' => 1000, 'vat' => 0, 'total' => 1000,
            'bank_account' => [$this->expense], 'memoi' => ['rent'], 'amount' => [1000],
        ];
    }

    private function lastCheque(): int
    {
        return (int) DB::table('tbl_expense_main')->where('memo', $this->tag.' cheque')->max('id');
    }

    private function journalPost(array $lines, array $override = []): array
    {
        $posted = [];
        foreach ($lines as $i => [$name, $debit, $credit]) {
            $posted[$i] = ['account' => (string) $this->acc[$name], 'debit' => $debit ?? '', 'credit' => $credit ?? ''];
        }

        return $override + [
            'saveenterjournal' => '1', 'date' => '15/06/2026', 'enterjournalbranch' => $this->branch, 'currency' => 1,
            'exchangerateenterjournal' => 1, 'memo' => $this->tag.' journal', 'lines' => $posted,
        ];
    }

    private function lastJournal(): int
    {
        return (int) DB::table('tbl_journal')->where('memo', $this->tag.' journal')->min('id');
    }

    private function formAction(string $name): TestAction
    {
        return TestAction::make($name)->schemaComponent('form-actions', 'content');
    }

    /** A received e-invoice of the sample provider (supplier Al Noor, in the branch). */
    private function receivedEInvoice(): int
    {
        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'trn' => '100123456700003', 'einvoice_start_date' => '2026-10-01']);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config(['einvoice.provider' => 'sample']);
        Storage::fake('local');
        ProviderFactory::swap(null);
        $this->refreshCaches();
        $this->row('tbl_party', ['party_name' => 'Al Noor Gold Refinery LLC', 'type' => 2, 'contact_number' => 'SNT-'.uniqid(), 'currency' => 1,
            'branch' => $this->branch, 'trn' => '100987654300003', 'country' => 'AE', 'vat_registered' => 1]);

        return (new InboundSync)->importXml((string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/invoice.xml')), (int) $this->admin->userid, 'invoice.xml')['id'];
    }

    // ---- Classic: Enter Cheque ------------------------------------------------------------------

    public function test_classic_cheque_form_has_both_buttons(): void
    {
        $this->get('/enterexpense?branch='.$this->branch)->assertOk()
            ->assertSee('id="saveenterexpense"', false)->assertSee('id="saveenterexpense_new"', false)
            ->assertSee('Save &amp; Close', false)->assertSee('Save &amp; New', false);
    }

    public function test_classic_cheque_save_and_close_goes_to_the_list(): void
    {
        $this->post('/enterexpense?branch='.$this->branch, $this->chequePost([SaveAndNew::FIELD => SaveAndNew::CLOSE]))
            ->assertRedirect('/viewexpenses')->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertGreaterThan(0, $this->lastCheque());

        // a post without the field (a form opened before the change) is a Save & Close too
        $this->post('/enterexpense?branch='.$this->branch, $this->chequePost())->assertRedirect('/viewexpenses');
    }

    public function test_classic_cheque_save_and_new_reopens_the_form_with_a_notice(): void
    {
        $this->post('/enterexpense?branch='.$this->branch.'&currency=1', $this->chequePost([SaveAndNew::FIELD => SaveAndNew::NEW]))
            ->assertRedirect('/enterexpense?branch='.$this->branch.'&currency=1');

        $id = $this->lastCheque();
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, DB::table('tbl_expense')->where('expense_id', $id)->count());
        $notice = session(SaveAndNew::NOTICE);
        $this->assertSame('Cheque #'.$id.' saved', $notice['text']);
        $this->assertSame(url('/viewexpense?id='.$id), $notice['url']);

        $this->withSession([SaveAndNew::NOTICE => $notice])->get('/enterexpense?branch='.$this->branch.'&currency=1')->assertOk()
            ->assertSee('Cheque #'.$id.' saved')->assertSee('ej-saved-notice', false);
    }

    public function test_classic_cheque_save_and_new_refusal_keeps_the_input(): void
    {
        $before = DB::table('tbl_expense_main')->count();

        // Credit Party without a party is refused, as before
        $this->from('/enterexpense?branch='.$this->branch)
            ->post('/enterexpense?branch='.$this->branch, $this->chequePost([SaveAndNew::FIELD => SaveAndNew::NEW, 'payment_mode' => ChequePayment::CREDIT_PARTY, 'party' => '']))
            ->assertRedirect('/enterexpense?branch='.$this->branch)
            ->assertSessionHas('swal')->assertSessionMissing(SaveAndNew::NOTICE)
            ->assertSessionHasInput('memo', $this->tag.' cheque');

        $this->assertSame($before, DB::table('tbl_expense_main')->count());
    }

    public function test_classic_cheque_save_and_new_from_a_received_einvoice_links_it_and_opens_a_plain_form(): void
    {
        $inbound = $this->receivedEInvoice();
        $url = '/enterexpense?branch='.$this->branch.'&'.EInvoiceReceivedUi::PARAM.'='.$inbound;

        $this->post($url, $this->chequePost([SaveAndNew::FIELD => SaveAndNew::NEW, EInvoiceReceivedUi::PARAM => $inbound, 'date' => '18/11/2026']))
            ->assertRedirect('/enterexpense?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE);

        $id = $this->lastCheque();
        $row = DB::table('tbl_einvoice_inbound')->where('id', $inbound)->first();
        $this->assertSame(['matched', 'expense', $id], [$row->status, $row->match_type, (int) $row->match_id]);
    }

    public function test_classic_single_line_cheque_buttons(): void
    {
        $this->get('/enterexpense1?branch='.$this->branch)->assertOk()->assertSee('id="saveenterexpense_new"', false);
        // tbl_expense has no creator / branch columns: the legacy insert fails silently and goes to the list,
        // Save & New included (nothing was saved, so no notice)
        $this->post('/enterexpense1?branch='.$this->branch, ['saveenterexpense' => 1, SaveAndNew::FIELD => SaveAndNew::NEW, 'date' => date('d/m/Y'),
            'taxtype' => 2, 'expense_account' => $this->bank, 'currency' => 1, 'bank_account' => $this->expense, 'subtotal' => 10, 'total' => 10])
            ->assertRedirect('/viewexpenses')->assertSessionMissing(SaveAndNew::NOTICE);
    }

    // ---- Classic: Enter Journal -----------------------------------------------------------------

    public function test_classic_journal_form_has_both_buttons(): void
    {
        $this->get('/enterjournal?branch='.$this->branch)->assertOk()
            ->assertSee('id="saveenterjournal"', false)->assertSee('id="saveenterjournal_new"', false)
            ->assertSee("$('#saveenterjournal, #saveenterjournal_new')", false);
    }

    public function test_classic_journal_save_and_close_goes_to_the_list(): void
    {
        $this->post('/enterjournal?branch='.$this->branch, $this->journalPost([['A', 100, null], ['B', null, 100]], [SaveAndNew::FIELD => SaveAndNew::CLOSE]))
            ->assertRedirect('/viewjournals')->assertSessionHasNoErrors()->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertGreaterThan(0, $this->lastJournal());
    }

    public function test_classic_journal_save_and_new_reopens_the_form_with_a_notice(): void
    {
        $this->post('/enterjournal?branch='.$this->branch.'&currency=1', $this->journalPost([['A', 100, null], ['B', 50, null], ['C', null, 150]], [SaveAndNew::FIELD => SaveAndNew::NEW]))
            ->assertRedirect('/enterjournal?branch='.$this->branch.'&currency=1')->assertSessionHasNoErrors();

        $entryNo = $this->lastJournal();
        $this->assertSame(2, DB::table('tbl_journal')->where('entry_no', $entryNo)->count());
        $this->assertSame(1, DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->where('action', 'Added')->count());
        $this->assertSame(['text' => 'Journal #'.$entryNo.' saved', 'url' => url('/viewjournal?id='.$entryNo), 'link' => 'View / Print'], session(SaveAndNew::NOTICE));
    }

    public function test_classic_unbalanced_journal_with_save_and_new_is_refused(): void
    {
        $before = DB::table('tbl_journal')->count();

        $this->from('/enterjournal?branch='.$this->branch)
            ->post('/enterjournal?branch='.$this->branch, $this->journalPost([['A', 100, null], ['C', null, 90]], [SaveAndNew::FIELD => SaveAndNew::NEW]))
            ->assertRedirect('/enterjournal?branch='.$this->branch)
            ->assertSessionHasErrors('lines')->assertSessionMissing(SaveAndNew::NOTICE)
            ->assertSessionHasInput('memo', $this->tag.' journal');

        $this->assertSame($before, DB::table('tbl_journal')->count());
    }

    public function test_classic_closed_period_journal_with_save_and_new_needs_the_password_then_reopens_the_form(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'snt-secret');
        $post = $this->journalPost([['A', 75, null], ['B', null, 75]], [SaveAndNew::FIELD => SaveAndNew::NEW, 'date' => '01/06/2025']);

        $this->from('/enterjournal?branch='.$this->branch)->post('/enterjournal?branch='.$this->branch, $post)
            ->assertRedirect('/enterjournal?branch='.$this->branch)->assertSessionHas('swal.title', 'Closed period !')->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertSame(0, $this->lastJournal());

        $this->post('/enterjournal?branch='.$this->branch, $post + ['closing_password' => 'snt-secret'])
            ->assertRedirect('/enterjournal?branch='.$this->branch)->assertSessionHas(SaveAndNew::NOTICE);
        $this->assertGreaterThan(0, $this->lastJournal());
    }

    // ---- Filament: CreateExpense ----------------------------------------------------------------

    private function panelCheque()
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->assertActionExists($this->formAction('create'), fn ($action) => $action->getLabel() === 'Save & Close')
            ->assertActionExists($this->formAction('createAnother'), fn ($action) => $action->getLabel() === 'Save & New')
            ->set('data.branch', $this->branch)
            ->set('data.taxtype', 2)
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->set('data.expense_account', $this->bank)
            ->set('data.memo', $this->tag.' cheque')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400, 'vat_recoverable' => true]]);
    }

    public function test_panel_cheque_save_and_close_goes_to_the_list(): void
    {
        $this->panelCheque()->call('saveAndClose')->assertHasNoErrors()->assertRedirect(ExpenseResource::getUrl('index'));
        $this->assertGreaterThan(0, $this->lastCheque());
    }

    public function test_panel_cheque_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        $page = $this->panelCheque()->call('createAnother')->assertHasNoErrors()->assertNoRedirect();

        $id = $this->lastCheque();
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, DB::table('tbl_expense')->where('expense_id', $id)->count());
        $page->assertNotified('Cheque #'.$id.' saved')
            ->assertSet('data.branch', $this->branch)
            ->assertSet('data.currency', 1)
            ->assertSet('data.memo', null)
            ->assertSet('data.expense_account', null)
            ->assertSet('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->assertCount('data.lines', 0);

        // the fresh form saves a second cheque
        $page->set('data.expense_account', $this->bank)->set('data.memo', $this->tag.' cheque')
            ->set('data.lines', ['l2' => ['bank_account' => $this->expense, 'memo' => 'rent 2', 'subtotal' => 50, 'vat_recoverable' => true]])
            ->call('createAnother')->assertHasNoErrors();
        $this->assertSame(2, DB::table('tbl_expense_main')->where('memo', $this->tag.' cheque')->count());
    }

    public function test_panel_cheque_save_and_new_from_a_received_einvoice_does_not_link_it_again(): void
    {
        $inbound = $this->receivedEInvoice();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::withQueryParams(['branch' => $this->branch, EInvoiceReceivedUi::PARAM => $inbound])->test(CreateExpense::class)
            ->assertSet('einvoiceInbound', $inbound)
            ->set('data.taxtype', 2)
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->set('data.expense_account', $this->bank)
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'refinery', 'subtotal' => 100, 'vat_recoverable' => true]])
            ->call('createAnother')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('einvoiceInbound', null)
            ->assertDontSee('Creating from received e-invoice');

        $first = (int) DB::table('tbl_einvoice_inbound')->where('id', $inbound)->value('match_id');
        $this->assertGreaterThan(0, $first);
        $this->assertSame('expense', DB::table('tbl_einvoice_inbound')->where('id', $inbound)->value('match_type'));
    }

    // ---- Filament: CreateJournal ----------------------------------------------------------------

    private function panelJournal(array $lines)
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Repeater::fake();

        return Livewire::withQueryParams(['branch' => $this->branch])->test(CreateJournal::class)
            ->assertCount('data.lines', 2)
            ->fillForm([
                'date' => '2026-06-15',
                'currency' => 1,
                'memo' => $this->tag.' journal',
                'lines' => array_map(fn ($l) => ['account' => (string) $this->acc[$l[0]], 'debit' => $l[1], 'credit' => $l[2]], $lines),
            ]);
    }

    public function test_panel_journal_save_and_close_goes_to_the_list(): void
    {
        $this->panelJournal([['A', 100, null], ['B', null, 100]])
            ->assertActionEnabled($this->formAction('create'))
            ->call('saveAndClose')->assertHasNoFormErrors()->assertRedirect(JournalResource::getUrl('index'));
        $this->assertGreaterThan(0, $this->lastJournal());
    }

    public function test_panel_journal_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        $page = $this->panelJournal([['A', 100, null], ['B', 50, null], ['C', null, 150]])
            ->assertActionEnabled($this->formAction('createAnother'))
            ->call('createAnother')->assertHasNoFormErrors()->assertNoRedirect();

        $entryNo = $this->lastJournal();
        $this->assertGreaterThan(0, $entryNo);
        $this->assertSame(2, DB::table('tbl_journal')->where('entry_no', $entryNo)->count());
        $this->assertSame(1, DB::table('tbl_journal_audit')->where('journal_id', $entryNo)->where('action', 'Added')->count());
        $page->assertNotified('Journal #'.$entryNo.' saved')
            ->assertSet('data.branch', $this->branch)
            ->assertSet('data.currency', 1)
            ->assertSet('data.memo', null)
            ->assertCount('data.lines', 2)
            ->assertSet('data.date', fn ($date) => str_starts_with((string) $date, date('Y-m-d')))
            ->assertSet('data.lines', fn ($lines) => collect($lines)->every(fn ($l) => blank($l['account'] ?? null) && blank($l['debit'] ?? null) && blank($l['credit'] ?? null)))
            ->assertActionDisabled($this->formAction('createAnother'));
    }

    public function test_panel_unbalanced_journal_with_save_and_new_is_refused(): void
    {
        $before = DB::table('tbl_journal')->count();

        $this->panelJournal([['A', 100, null], ['B', null, 90]])
            ->assertActionDisabled($this->formAction('create'))
            ->assertActionDisabled($this->formAction('createAnother'))
            ->call('createAnother')
            ->assertHasErrors(['data.lines'])
            ->assertNotified('Not saved !')
            ->assertNoRedirect()
            ->assertSet('data.memo', $this->tag.' journal');

        $this->assertSame($before, DB::table('tbl_journal')->count());
    }

    public function test_panel_closed_period_journal_with_save_and_new_resumes_as_save_and_new(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'snt-secret');

        $page = $this->panelJournal([['A', 75, null], ['B', null, 75]])
            ->fillForm(['date' => '2025-06-01'])
            ->call('createAnother')
            ->assertActionMounted('closingPassword');
        $this->assertSame(0, $this->lastJournal());

        $page->fillForm(['closing_password' => 'snt-secret'])->callMountedAction()->assertNoRedirect();
        $entryNo = $this->lastJournal();
        $this->assertGreaterThan(0, $entryNo);
        $page->assertNotified('Journal #'.$entryNo.' saved')
            ->assertSet('data.memo', null)
            ->assertSet('data.branch', $this->branch)
            ->assertCount('data.lines', 2);
    }
}
