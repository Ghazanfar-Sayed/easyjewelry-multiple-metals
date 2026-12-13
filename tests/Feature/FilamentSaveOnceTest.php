<?php

namespace Tests\Feature;

use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Support\FilamentSaveOnce;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A Filament pop-up or page that creates something saves it once (App\Filament\Support\FilamentSaveOnce):
 * when the answer to Save is lost on a bad connection, the browser keeps the same screen and a second
 * press sends it again. A clone of the Livewire test component taken before Save is that second press:
 * it sends the very same screen the first press sent.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FilamentSaveOnceTest.php
 */
class FilamentSaveOnceTest extends TestCase
{
    use InsertsLegacyRows;

    private const MEMO = 'PSO payment';

    private const PHONE = '+971501119988';

    private const TRANSFER_MEMO = 'PSO transfer';

    private const JOURNAL_MEMO = 'PSO journal';

    private int $branch;

    private int $party;

    private int $till;

    /** The second account of the journal tests (made on first use). */
    private ?int $otherAccount = null;

    /** @var array{0: int, 1: int} Two accounts of the first branch, for the Enter Bank Transfer pop-up. */
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['cache.default' => 'array']);
        FilamentSaveOnce::$waitMs = 0;

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'PSO Branch']);
        $this->party = $this->row('tbl_party', ['party_name' => 'PSO Party', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501239901', 'type' => PartyType::RETAIL]);
        $this->till = $this->row('tbl_account', [
            'name' => 'PSO Till', 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => $this->branch, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);

        $firstBranch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->accounts = array_map(fn (string $name) => $this->row('tbl_account', [
            'name' => $name, 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => $firstBranch, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]), ['PSO From', 'PSO To']);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        FilamentSaveOnce::$waitMs = 20000;

        parent::tearDown();
    }

    private function payment(array $overrides = []): array
    {
        return array_merge([
            'branch' => $this->branch, 'transactionrefnumber' => '', 'type' => 1, 'method' => 1, 'date' => date('Y-m-d'),
            'party' => $this->party, 'currency' => 1, 'memo' => self::MEMO, 'bank_account' => $this->till, 'amount' => 1000,
        ], $overrides);
    }

    private function saved(): int
    {
        return DB::table('tbl_transaction_currency')->where('memo', self::MEMO)->count();
    }

    /** The Enter Transaction pop-up, open and filled in. */
    private function filledPopup(array $overrides = []): Testable
    {
        return Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch])
            ->fillForm($this->payment($overrides));
    }

    public function test_save_sent_again_after_a_lost_answer_saves_the_payment_once(): void
    {
        $page = $this->filledPopup();
        $resent = clone $page;

        $page->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted('create');
        $id = (int) DB::table('tbl_transaction_currency')->where('memo', self::MEMO)->value('id');

        $resent->callMountedAction()
            ->assertActionNotMounted('create')
            ->assertNotified('Already saved');

        $this->assertSame(1, $this->saved());
        $this->assertSame(1, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Added')->count());
    }

    public function test_the_same_payment_entered_again_in_a_new_popup_is_saved_again(): void
    {
        Livewire::test(ListTransactionCurrencies::class)
            ->callAction('create', $this->payment(), ['branch' => $this->branch])
            ->assertHasNoFormErrors()
            ->callAction('create', $this->payment(), ['branch' => $this->branch])
            ->assertHasNoFormErrors();

        $this->assertSame(2, $this->saved());
    }

    public function test_save_and_new_gives_the_next_entry_its_own_save(): void
    {
        $page = $this->filledPopup();
        $resent = clone $page;

        $page->callMountedAction(['another' => true])->assertHasNoFormErrors()->assertActionMounted('create');
        $page->fillForm($this->payment())->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted('create');
        $this->assertSame(2, $this->saved());

        // the first Save & New, sent again, is still the first payment
        $resent->callMountedAction(['another' => true])->assertNotified('Already saved');
        $this->assertSame(2, $this->saved());
    }

    public function test_a_refused_save_can_be_sent_again(): void
    {
        $page = $this->filledPopup(['party' => null]);
        $retry = clone $page;

        $page->callMountedAction()->assertHasFormErrors(['party'])->assertActionMounted('create');
        $this->assertSame(0, $this->saved());

        // the refusal saved nothing: the same pop-up may be sent again, here with the party picked
        $retry->fillForm($this->payment())->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted('create');
        $this->assertSame(1, $this->saved());
    }

    public function test_add_party_inside_the_popup_sent_again_adds_the_party_once(): void
    {
        $page = Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch])
            ->mountAction(TestAction::make('createOption')->schemaComponent('party', 'mountedActionSchema0'))
            ->fillForm(['party_name' => 'PSO New Party', 'type' => PartyType::RETAIL, 'contact_number' => self::PHONE, 'currency' => 1]);
        $resent = clone $page;

        $page->callMountedAction()->assertHasNoFormErrors();
        $resent->callMountedAction()->assertNotified('Already saved')->assertActionMounted('create');

        $this->assertSame(1, DB::table('tbl_party')->where('contact_number', self::PHONE)->count());
    }

    // ------------------------------------------------------------------ full pages (Enter Journal)

    /** @return array<string, mixed> a balanced two-line journal between the branch's till and a second account */
    private function journal(array $overrides = []): array
    {
        $other = $this->otherAccount ??= $this->row('tbl_account', [
            'name' => 'PSO Other', 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => $this->branch, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);

        return array_merge([
            'date' => date('Y-m-d'), 'currency' => 1, 'memo' => self::JOURNAL_MEMO,
            'lines' => [
                ['account' => (string) $this->till, 'debit' => 100, 'credit' => null],
                ['account' => (string) $other, 'debit' => null, 'credit' => 100],
            ],
        ], $overrides);
    }

    private function journals(): int
    {
        return DB::table('tbl_journal')->where('memo', self::JOURNAL_MEMO)->distinct()->count('entry_no');
    }

    private function journalPage(array $overrides = []): Testable
    {
        Repeater::fake();

        return Livewire::withQueryParams(['branch' => $this->branch])->test(CreateJournal::class)->fillForm($this->journal($overrides));
    }

    public function test_save_on_a_page_sent_again_saves_the_journal_once(): void
    {
        $page = $this->journalPage();
        $resent = clone $page;

        $page->call('create')->assertHasNoFormErrors()->assertRedirect();
        $redirect = $page->effects['redirect'] ?? null;

        // sent where the first save went, with the note
        $resent->call('create')
            ->assertRedirect($redirect)
            ->assertNotified('Already saved');

        $this->assertSame(1, $this->journals());
    }

    public function test_save_and_close_after_a_lost_save_and_new_is_a_repeat_too(): void
    {
        $page = $this->journalPage();
        $resent = clone $page;

        // (asserting its "saved" notification takes it, so the next assertion sees the repeat's note)
        $page->call('createAnother')->assertHasNoFormErrors()->assertNoRedirect()->assertNotified();
        // the fresh form is a new save
        $page->fillForm($this->journal())->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, $this->journals());

        // the answer to Save & New was lost and Save & Close was pressed on the old form
        $resent->call('create')->assertNotified('Already saved');
        $this->assertSame(2, $this->journals());
    }

    public function test_a_refused_page_save_can_be_sent_again(): void
    {
        $page = $this->journalPage(['date' => null]);
        $retry = clone $page;

        $page->call('create')->assertHasFormErrors(['date']);
        $this->assertSame(0, $this->journals());

        $retry->fillForm($this->journal())->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, $this->journals());
    }

    // ------------------------------------------------------------------ Enter Bank Transfer pop-up

    private function transfer(array $overrides = []): array
    {
        return array_merge([
            'date' => date('Y-m-d'), 'from_bank_account' => $this->accounts[0], 'amount' => 80,
            'to_bank_account' => $this->accounts[1], 'memo' => self::TRANSFER_MEMO,
        ], $overrides);
    }

    private function transfers(): int
    {
        return DB::table('tbl_bank_transfer')->where('memo', self::TRANSFER_MEMO)->count();
    }

    public function test_save_on_the_transfer_popup_sent_again_saves_the_transfer_once(): void
    {
        $page = Livewire::test(ListBankTransfers::class)->mountAction('create')->fillForm($this->transfer());
        $resent = clone $page;

        $page->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted('create');
        $resent->callMountedAction()->assertActionNotMounted('create')->assertNotified('Already saved');

        $this->assertSame(1, $this->transfers());
    }
}
