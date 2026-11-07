<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionCurrencies\Pages\ViewTransactionCurrency;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Models\User;
use App\Support\ClosingDate;
use App\Support\MetalTransactionKind;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Enter / Edit Metal and Currency Transaction are modals of the list and view pages (like "Open Position"),
 * there is no create or edit page: the currency modals save like the legacy controllers, a linked currency
 * transaction stays locked, a closed period asks for the closing-date password inside the modal, and the
 * sidebar / daily report links open the modal through ?action=.
 * (The metal modals themselves are covered by MetalTransactionKindTest.)
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TransactionModalsTest.php
 */
class TransactionModalsTest extends TestCase
{
    private const BRANCH = 1;

    protected User $admin;

    protected int $party = 0;

    protected int $bank = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->party = (int) DB::table('tbl_party')->where('branch', self::BRANCH)->where('currency', 1)->orderBy('id')->value('id');
        $this->bank = (int) DB::table('tbl_account')->insertGetId([
            'name' => 'Modal test cash', 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => self::BRANCH, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function currencyData(array $overrides = []): array
    {
        return array_merge([
            'branch' => self::BRANCH,
            'transactionrefnumber' => 'TC-MODAL',
            'type' => 2,
            'method' => 1,
            'date' => date('Y-m-d'),
            'party' => $this->party,
            'currency' => 1,
            'memo' => 'modal',
            'bank_account' => $this->bank,
            'amount' => 125.5,
        ], $overrides);
    }

    private function lastCurrency(): ?object
    {
        return DB::table('tbl_transaction_currency')->orderByDesc('id')->first();
    }

    public function test_a_currency_transaction_is_entered_in_the_list_modal(): void
    {
        $before = DB::table('tbl_transaction_currency')->count();

        Livewire::test(ListTransactionCurrencies::class)
            ->callAction('create', $this->currencyData(), ['branch' => self::BRANCH])
            ->assertHasNoFormErrors();

        $row = $this->lastCurrency();
        $this->assertSame($before + 1, DB::table('tbl_transaction_currency')->count());
        $this->assertSame(
            [2, 1, $this->party, 1, $this->bank, self::BRANCH, (int) $this->admin->userid, 'TC-MODAL'],
            [(int) $row->type, (int) $row->method, (int) $row->party, (int) $row->currency, (int) $row->bank_account, (int) $row->branch, (int) $row->creator, $row->transactionrefnumber],
        );
        $this->assertEqualsWithDelta(125.5, (float) $row->amount, 1e-9);
        $this->assertSame(1, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $row->id)->where('action', 'Added')->count());
    }

    public function test_a_currency_transaction_is_edited_in_the_row_modal(): void
    {
        $id = (int) TransactionCurrencyActions::store($this->currencyData())->getKey();

        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction(TestAction::make('edit')->table($id))
            ->assertSchemaStateSet(['party' => $this->party, 'bank_account' => $this->bank, 'memo' => 'modal'])
            ->fillForm(['amount' => 200, 'memo' => 'edited'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        $this->assertEqualsWithDelta(200.0, (float) $row->amount, 1e-9);
        $this->assertSame('edited', $row->memo);
        $this->assertSame(1, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Edited')->count());
    }

    public function test_a_linked_currency_transaction_cannot_be_edited(): void
    {
        $id = (int) TransactionCurrencyActions::store($this->currencyData())->getKey();
        DB::table('tbl_transaction_currency')->where('id', $id)->update(['invoiceidpaid' => 999999]);

        Livewire::test(ListTransactionCurrencies::class)->assertActionDisabled(TestAction::make('edit')->table($id));
        Livewire::test(ViewTransactionCurrency::class, ['record' => $id])->assertActionDisabled('edit');
    }

    public function test_a_closed_period_needs_the_closing_password_in_the_modal(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'modal-secret');
        $closed = ClosingDate::instance()->globalDate();
        $before = DB::table('tbl_transaction_currency')->count();

        $page = Livewire::test(ListTransactionCurrencies::class)
            ->callAction('create', $this->currencyData(['date' => $closed]), ['branch' => self::BRANCH])
            ->assertActionMounted('create')
            ->assertNotified(ClosedPeriodException::TITLE);
        $this->assertSame($before, DB::table('tbl_transaction_currency')->count());

        $page->fillForm(['closing_password' => 'modal-secret'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame($before + 1, DB::table('tbl_transaction_currency')->count());
        $this->assertSame($closed, $this->lastCurrency()->date);
    }

    public function test_the_links_open_the_modals(): void
    {
        $id = (int) TransactionCurrencyActions::store($this->currencyData())->getKey();

        $this->get(TransactionMetalResource::createUrl(MetalTransactionKind::P2P))->assertOk()
            ->assertSee("mountAction('createP2p'", false);
        $this->get(TransactionCurrencyResource::editUrl($id))->assertOk()
            ->assertSee("mountAction('edit'", false);
        $this->get('/admin/transaction-metals/create')->assertNotFound();
        $this->get('/admin/transaction-currencies/'.$id.'/edit')->assertNotFound();
    }
}
