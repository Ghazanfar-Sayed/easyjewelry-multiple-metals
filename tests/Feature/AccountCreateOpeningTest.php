<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Models\Account;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * QuickBooks "Opening balance ... as of" on the Add Account form: the signed amount, its date and the
 * shareholder on the other side land on the columns the "Opening balance" action fills
 * (currency_opening_balance, opening_edit_date, opening_from_party) and in the opening audit log.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AccountCreateOpeningTest.php
 */
class AccountCreateOpeningTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $otherBranch;

    private int $shareholder;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        Account::flushTree();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Create Opening Branch']);
        $this->otherBranch = $this->row('tbl_branch', ['name' => 'Create Opening Other Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Account::flushTree();

        parent::tearDown();
    }

    private function account(string $name): object
    {
        return DB::table('tbl_account')->where('name', $name)->where('branch', $this->branch)->firstOrFail();
    }

    private function form(string $name)
    {
        return Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 1, 'name' => $name, 'currency' => 1])
            ->set('data.branch', $this->branch);
    }

    public function test_the_add_form_saves_the_opening_with_its_date_and_shareholder(): void
    {
        $this->form('CreateOpening Bank')
            ->assertFormFieldIsVisible('opening_balance')
            ->assertFormFieldIsVisible('opening_date')
            ->assertFormFieldIsVisible('opening_from_party')
            ->assertFormSet(['opening_date' => date('Y-m-d'), 'opening_from_party' => $this->shareholder])
            ->set('data.opening_balance', 1500)
            ->set('data.opening_date', '2026-01-01')
            ->call('create')
            ->assertHasNoFormErrors();

        $account = $this->account('CreateOpening Bank');
        $this->assertEqualsWithDelta(1500, (float) $account->currency_opening_balance, 1e-9);
        $this->assertSame('2026-01-01', substr((string) $account->opening_edit_date, 0, 10));
        $this->assertSame((int) $this->admin->userid, (int) $account->opening_editor);
        $this->assertSame($this->shareholder, (int) $account->opening_from_party);

        // money in the bank credits the shareholder
        $this->assertEqualsWithDelta(-1500, fetchpartbal($this->shareholder)[2], 1e-9);

        $audit = DB::table('tbl_account_opening_audit')->where('account_id', $account->id)->get();
        $this->assertCount(1, $audit);
    }

    public function test_a_credit_opening_is_saved_negative(): void
    {
        $this->form('CreateOpening Overdraft')
            ->set('data.opening_balance', -400)
            ->call('create')
            ->assertHasNoFormErrors();

        $account = $this->account('CreateOpening Overdraft');
        $this->assertEqualsWithDelta(-400, (float) $account->currency_opening_balance, 1e-9);
        $this->assertSame(date('Y-m-d'), substr((string) $account->opening_edit_date, 0, 10), 'As of defaults to today');
        $this->assertEqualsWithDelta(400, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_no_opening_leaves_the_opening_columns_alone(): void
    {
        $this->form('CreateOpening Empty')->call('create')->assertHasNoFormErrors();

        $account = $this->account('CreateOpening Empty');
        $this->assertEquals(0, (float) $account->currency_opening_balance);
        $this->assertSame(0, (int) $account->opening_editor);
        $this->assertSame(0, (int) $account->opening_from_party);
        $this->assertSame(0, DB::table('tbl_account_opening_audit')->where('account_id', $account->id)->count());
    }

    public function test_an_opening_needs_a_shareholder_of_the_branch(): void
    {
        $this->form('CreateOpening NoFrom')
            ->set('data.opening_balance', 100)
            ->set('data.opening_from_party', null)
            ->call('create')
            ->assertHasFormErrors(['opening_from_party' => 'required']);

        $this->form('CreateOpening WrongFrom')
            ->set('data.opening_balance', 100)
            ->set('data.opening_from_party', (int) Party::defaultShareholder($this->otherBranch))
            ->call('create')
            ->assertHasFormErrors(['opening_from_party']);
    }

    public function test_changing_the_branch_takes_its_default_shareholder(): void
    {
        $this->form('CreateOpening Moved')
            ->set('data.branch', $this->otherBranch)
            ->assertFormSet(['opening_from_party' => (int) Party::defaultShareholder($this->otherBranch)]);
    }

    public function test_the_edit_form_has_no_opening_fields(): void
    {
        $id = $this->row('tbl_account', ['name' => 'CreateOpening Edit', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormFieldIsHidden('opening_balance')
            ->assertFormFieldIsHidden('opening_date')
            ->assertFormFieldIsHidden('opening_from_party');
    }

    public function test_the_opening_action_keeps_its_as_of_date(): void
    {
        $id = $this->row('tbl_account', [
            'name' => 'CreateOpening Action', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 50, 'opening_edit_date' => '2026-03-15', 'opening_editor' => $this->admin->userid,
            'opening_from_party' => $this->shareholder,
        ]);

        Livewire::test(ListAccounts::class)
            ->mountTableAction('opening', $id)
            ->assertTableActionDataSet(['opening_edit_date' => '2026-03-15'])
            ->setTableActionData(['currency_opening_balance' => 75])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $account = DB::table('tbl_account')->where('id', $id)->first();
        $this->assertEqualsWithDelta(75, (float) $account->currency_opening_balance, 1e-9);
        $this->assertSame('2026-03-15', substr((string) $account->opening_edit_date, 0, 10));
    }
}
