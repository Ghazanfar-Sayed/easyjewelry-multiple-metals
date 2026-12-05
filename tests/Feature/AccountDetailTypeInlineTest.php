<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Models\Account;
use App\Models\Role;
use App\Models\User;
use App\Support\LegacyAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * QuickBooks "+ Add new" in the Detail Type list: a detail type (tbl_subaccount) is added from inside
 * the Add / Edit Account form, in Filament (the select's "+") and in Classic (POST /ajax/ajaxadddetailtype).
 * Editing, the account type stays and the detail type can change within it (Account::detailTypeError()).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AccountDetailTypeInlineTest.php
 */
class AccountDetailTypeInlineTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $rent;

    private int $office;

    private int $loanSub;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'DT Inline Branch']);
        $this->rent = $this->row('tbl_subaccount', ['name' => 'DT Inline Rent', 'type' => 2]);
        $this->office = $this->row('tbl_subaccount', ['name' => 'DT Inline Office', 'type' => 2]);
        $this->loanSub = $this->row('tbl_subaccount', ['name' => 'DT Inline Bank Loan', 'type' => 5]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        LegacyAccess::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function createOption(): TestAction
    {
        return TestAction::make('createOption')->schemaComponent('subaccount');
    }

    private function account(string $name, int $parentcategory): int
    {
        return $this->row('tbl_account', [
            'name' => $name, 'type' => 2, 'parentcategory' => $parentcategory, 'currency' => 1, 'branch' => $this->branch,
        ]);
    }

    private function subId(string $name, int $type): ?int
    {
        $id = DB::table('tbl_subaccount')->where('name', $name)->where('type', $type)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** A role with these permissions that may open the accounts pages, and a user wearing it. */
    private function userAllowed(array $permissions): User
    {
        static $n = 0;
        $n++;
        $role = Role::create(['name' => 'DT test role '.$n, 'allowedurls' => 'viewaccounts']);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }
        LegacyAccess::flush();

        return User::create([
            'username' => 'dt.test'.$n,
            'useremail' => 'dt.test'.$n.'@example.com',
            'password' => Hash::make('secret'),
            'role' => $role->id,
            'branch' => 0,
            'deleted' => 0,
            'last_activity' => now(),
            'ipv4' => '',
            'info' => '',
            'notes' => '',
            'color' => '',
            'dppicid' => 0,
        ]);
    }

    // ------------------------------------------------------------------ Filament

    public function test_filament_create_adds_a_detail_type_inline_and_selects_it(): void
    {
        $page = Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 6])
            ->assertSee('Not in the list? Click + to add a new detail type right here.')
            ->assertActionVisible($this->createOption())
            ->callAction($this->createOption(), data: ['name' => 'DT Inline Deposits', 'type' => 7])
            ->assertHasNoActionErrors();

        $id = $this->subId('DT Inline Deposits', 7);
        $this->assertNotNull($id, 'saved into tbl_subaccount');

        $page->assertSet('data.subaccount', $id)
            ->assertSet('data.type', 7) // the account type follows the new detail type
            ->fillForm(['name' => 'DT Inline Deposit Account', 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_account')->where('name', 'DT Inline Deposit Account')->first();
        $this->assertSame(7, (int) $row->type);
        $this->assertSame($id, (int) $row->parentcategory);
    }

    public function test_the_inline_detail_type_starts_on_the_forms_type(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 2])
            ->mountAction($this->createOption())
            ->assertSchemaStateSet(['type' => 2], 'mountedActionSchema0');
    }

    public function test_a_duplicate_detail_type_is_refused(): void
    {
        $before = DB::table('tbl_subaccount')->count();

        $page = Livewire::test(CreateAccount::class)
            ->callAction($this->createOption(), data: ['name' => 'DT Inline Rent', 'type' => 2])
            ->assertHasActionErrors(['name' => 'unique'])
            ->assertSet('data.subaccount', null);

        $this->assertContains('Duplicate Detail Type', $page->errors()->all());

        $this->assertSame($before, DB::table('tbl_subaccount')->count());
    }

    public function test_the_same_name_under_another_type_is_allowed(): void
    {
        Livewire::test(CreateAccount::class)
            ->callAction($this->createOption(), data: ['name' => 'DT Inline Rent', 'type' => 4])
            ->assertHasNoActionErrors();

        $this->assertNotNull($this->subId('DT Inline Rent', 4));
    }

    public function test_filament_edit_changes_the_detail_type_within_the_type(): void
    {
        $id = $this->account('DT Inline Edit', $this->rent);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormFieldIsDisabled('type')
            ->assertFormFieldIsEnabled('subaccount')
            ->fillForm(['subaccount' => $this->office])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_account')->where('id', $id)->first();
        $this->assertSame(2, (int) $row->type);
        $this->assertSame($this->office, (int) $row->parentcategory);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->fillForm(['subaccount' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(2, (int) DB::table('tbl_account')->where('id', $id)->value('parentcategory'), 'None: the type itself');
    }

    public function test_filament_edit_refuses_a_detail_type_of_another_type(): void
    {
        $id = $this->account('DT Inline Edit Other', $this->rent);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormFieldExists('subaccount', fn ($field) => ! array_key_exists($this->loanSub, $field->getOptions())
                && array_key_exists($this->office, $field->getOptions()))
            ->set('data.subaccount', $this->loanSub)
            ->call('save')
            ->assertHasFormErrors(['subaccount']);

        $row = DB::table('tbl_account')->where('id', $id)->first();
        $this->assertSame(2, (int) $row->type);
        $this->assertSame($this->rent, (int) $row->parentcategory);
    }

    public function test_filament_edit_cannot_change_the_account_type(): void
    {
        $id = $this->account('DT Inline Type Kept', 2);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->set('data.type', 5)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(2, (int) DB::table('tbl_account')->where('id', $id)->value('type'));
    }

    public function test_filament_edit_adds_a_detail_type_of_the_accounts_own_type(): void
    {
        $id = $this->account('DT Inline Edit Add', 2);

        $page = Livewire::test(EditAccount::class, ['record' => $id])
            ->callAction($this->createOption(), data: ['name' => 'DT Inline Utilities'])
            ->assertHasNoActionErrors();

        $sub = $this->subId('DT Inline Utilities', 2);
        $this->assertNotNull($sub, 'the account type, not the posted one');
        $this->assertNull($this->subId('DT Inline Utilities', 5));

        $page->assertSet('data.subaccount', $sub)->call('save')->assertHasNoFormErrors();

        $this->assertSame($sub, (int) DB::table('tbl_account')->where('id', $id)->value('parentcategory'));
    }

    public function test_a_shareholders_account_keeps_everything_locked(): void
    {
        $id = $this->row('tbl_account', [
            'name' => 'DT Inline Shareholders', 'type' => Account::SHAREHOLDERS, 'parentcategory' => Account::SHAREHOLDERS,
            'currency' => 1, 'branch' => $this->branch,
        ]);

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormFieldIsDisabled('type')
            ->assertFormFieldIsDisabled('subaccount')
            ->assertDontSee('Not in the list? Click + to add a new detail type right here.');
    }

    public function test_a_user_without_account_create_gets_no_plus(): void
    {
        $id = $this->account('DT Inline No Create', 2);

        $this->actingAs($this->userAllowed(['account.view', 'account.edit']));

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertActionHidden($this->createOption())
            ->assertDontSee('Not in the list? Click + to add a new detail type right here.');

        // another account: the first one is now open (edit-locked) by the other user
        $id = $this->account('DT Inline May Create', 2);
        $this->actingAs($this->userAllowed(['account.view', 'account.edit', 'account.create']));

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertActionVisible($this->createOption())
            ->assertSee('Not in the list? Click + to add a new detail type right here.');
    }

    // ------------------------------------------------------------------ Classic

    public function test_classic_ajax_adds_a_detail_type(): void
    {
        $response = $this->postJson('/ajax/ajaxadddetailtype', ['name' => 'DT Inline Classic', 'type' => 2])->assertOk();

        $id = $this->subId('DT Inline Classic', 2);
        $this->assertNotNull($id);
        $response->assertJson(['id' => $id, 'type' => 2, 'value' => '2-'.$id, 'label' => 'Expense > DT Inline Classic']);
    }

    public function test_classic_ajax_refuses_a_duplicate_and_bad_types(): void
    {
        $before = DB::table('tbl_subaccount')->count();

        $this->postJson('/ajax/ajaxadddetailtype', ['name' => 'DT Inline Rent', 'type' => 2])
            ->assertStatus(422)->assertJson(['message' => 'Duplicate Detail Type']);
        $this->postJson('/ajax/ajaxadddetailtype', ['name' => 'DT Inline Equity', 'type' => Account::SHAREHOLDERS])
            ->assertStatus(422);
        $this->postJson('/ajax/ajaxadddetailtype', ['name' => '  ', 'type' => 2])
            ->assertStatus(422);

        $this->assertSame($before, DB::table('tbl_subaccount')->count());
    }

    public function test_classic_ajax_needs_account_create(): void
    {
        $this->actingAs($this->userAllowed(['account.view', 'account.edit']));

        $this->postJson('/ajax/ajaxadddetailtype', ['name' => 'DT Inline Denied', 'type' => 2])->assertForbidden();

        $this->assertNull($this->subId('DT Inline Denied', 2));
    }

    private function classicEdit(int $id, string $posted)
    {
        return $this->post('/modals/modaleditaccount', [
            'editaccountid' => $id, 'nameeditaccount' => 'DT Inline Classic Edit', 'descriptioneditaccount' => '',
            'typeeditaccount' => $posted, 'currencyeditaccount' => 1, 'brancheditaccount' => $this->branch,
        ])->assertRedirect();
    }

    public function test_classic_edit_moves_an_account_within_its_type(): void
    {
        $id = $this->account('DT Inline Classic Edit', $this->rent);

        $this->classicEdit($id, '2-'.$this->office);
        $this->assertSame($this->office, (int) DB::table('tbl_account')->where('id', $id)->value('parentcategory'));

        $this->classicEdit($id, '2');
        $this->assertSame(2, (int) DB::table('tbl_account')->where('id', $id)->value('parentcategory'), 'None');

        $this->classicEdit($id, '2-'.$this->rent);
        $row = DB::table('tbl_account')->where('id', $id)->first();
        $this->assertSame(2, (int) $row->type);
        $this->assertSame($this->rent, (int) $row->parentcategory);
    }

    public function test_classic_edit_refuses_another_type(): void
    {
        $id = $this->account('DT Inline Classic Edit', $this->rent);

        foreach (['5-'.$this->loanSub, '2-'.$this->loanSub, '5'] as $posted) {
            $this->classicEdit($id, $posted);

            $row = DB::table('tbl_account')->where('id', $id)->first();
            $this->assertSame(2, (int) $row->type, $posted);
            $this->assertSame($this->rent, (int) $row->parentcategory, $posted);
        }
    }

    public function test_classic_modals_offer_the_inline_detail_type(): void
    {
        $this->get('/viewaccounts')->assertOk()
            ->assertSee('Not in the list? Use "Add detail type" to add one right here.', false)
            ->assertSee('ajax/ajaxadddetailtype', false)
            ->assertSee('window.ejLimitEditAccountType(data[\'type\'])', false);
    }
}
