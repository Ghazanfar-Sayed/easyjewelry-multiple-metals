<?php

namespace Tests\Feature;

use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Support\PopupSaveOnce;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A Filament pop-up that creates something saves it once (App\Filament\Support\PopupSaveOnce): when the
 * answer to Save is lost on a bad connection, the browser keeps the same pop-up and a second press sends
 * it again. A clone of the Livewire test component taken before Save is that second press: it sends the
 * very same pop-up the first press sent.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PopupSaveOnceTest.php
 */
class PopupSaveOnceTest extends TestCase
{
    use InsertsLegacyRows;

    private const MEMO = 'PSO payment';

    private const PHONE = '+971501119988';

    private int $branch;

    private int $party;

    private int $till;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['cache.default' => 'array']);
        PopupSaveOnce::$waitMs = 0;

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'PSO Branch']);
        $this->party = $this->row('tbl_party', ['party_name' => 'PSO Party', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501239901', 'type' => PartyType::RETAIL]);
        $this->till = $this->row('tbl_account', [
            'name' => 'PSO Till', 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => $this->branch, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        PopupSaveOnce::$waitMs = 20000;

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
}
