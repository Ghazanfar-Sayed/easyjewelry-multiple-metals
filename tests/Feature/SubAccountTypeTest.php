<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\SubAccounts\Pages\EditSubAccount;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A sub account belongs to one type, and every account under it takes that type: the type follows
 * the sub account on both add forms, and neither the sub account's type nor its accounts' can change.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SubAccountTypeTest.php
 */
class SubAccountTypeTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $sub;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Sub Type Branch']);

        // the id is well above the type codes: parentcategory holds either one
        $this->sub = $this->row('tbl_subaccount', ['id' => 5000, 'name' => 'Sub Type Rent', 'type' => 2]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function account(string $name): ?object
    {
        return DB::table('tbl_account')->where('name', $name)->first();
    }

    private function accountUnderSub(string $name): int
    {
        return $this->row('tbl_account', [
            'name' => $name, 'type' => 2, 'parentcategory' => $this->sub, 'currency' => 1, 'branch' => $this->branch,
        ]);
    }

    public function test_choosing_a_sub_account_fills_in_its_type_and_locks_it(): void
    {
        Livewire::test(CreateAccount::class)
            ->assertFormFieldIsEnabled('type')
            ->set('data.subaccount', $this->sub)
            ->assertSet('data.type', 2)
            ->assertFormFieldIsDisabled('type')
            ->set('data.subaccount', null)
            ->assertFormFieldIsEnabled('type');
    }

    public function test_the_filament_form_saves_the_sub_accounts_type(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['name' => 'Sub Type Office', 'currency' => 1, 'branch' => $this->branch])
            ->set('data.subaccount', $this->sub)
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->account('Sub Type Office');

        $this->assertSame(2, (int) $row->type);
        $this->assertSame($this->sub, (int) $row->parentcategory);
    }

    public function test_the_filament_form_cannot_save_another_type_under_a_sub_account(): void
    {
        $data = AccountResource::applyParentCategory(['type' => 1, 'subaccount' => $this->sub]);

        $this->assertSame(2, $data['type']);
        $this->assertSame($this->sub, $data['parentcategory']);
    }

    public function test_an_account_with_no_sub_account_keeps_the_chosen_type(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['name' => 'Sub Type Plain', 'type' => 1, 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->account('Sub Type Plain');

        $this->assertSame(1, (int) $row->type);
        $this->assertSame(1, (int) $row->parentcategory);
    }

    public function test_every_sub_account_is_offered_with_its_type(): void
    {
        $this->assertSame('Expense > Sub Type Rent', AccountResource::subAccountOptions()[$this->sub]);
    }

    public function test_the_filament_edit_form_keeps_the_type_and_sub_account(): void
    {
        $id = $this->accountUnderSub('Sub Type Keep');

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormFieldIsDisabled('type')
            // the detail type can change, within the account's own type (AccountDetailTypeInlineTest)
            ->assertFormFieldIsEnabled('subaccount')
            ->fillForm(['name' => 'Sub Type Kept'])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = $this->account('Sub Type Kept');

        $this->assertSame(2, (int) $row->type);
        $this->assertSame($this->sub, (int) $row->parentcategory);
    }

    public function test_a_sub_accounts_own_type_cannot_change(): void
    {
        $this->accountUnderSub('Sub Type Under');

        Livewire::test(EditSubAccount::class, ['record' => $this->sub])
            ->assertFormFieldIsDisabled('type')
            ->set('data.type', 5)
            ->fillForm(['name' => 'Sub Type Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_subaccount')->where('id', $this->sub)->first();

        $this->assertSame('Sub Type Renamed', $row->name, 'the name can still be edited');
        $this->assertSame(2, (int) $row->type);
    }

    public function test_the_classic_add_form_takes_the_type_from_the_sub_account(): void
    {
        $this->post('/modals/modaladdaccount', [
            'nameaddaccount' => 'Sub Type Classic', 'typeaddaccount' => '1-'.$this->sub, 'descriptionaddaccount' => '',
            'currencyaddaccount' => 1, 'branchaddaccount' => $this->branch,
        ])->assertRedirect();

        $row = $this->account('Sub Type Classic');

        $this->assertSame(2, (int) $row->type, 'the sub account decides, not the posted type');
        $this->assertSame($this->sub, (int) $row->parentcategory);
    }

    public function test_the_classic_edit_form_keeps_an_account_under_its_sub_account(): void
    {
        $id = $this->accountUnderSub('Sub Type Classic Keep');

        foreach (['5', '5-'.$this->sub] as $posted) {
            $this->post('/modals/modaleditaccount', [
                'editaccountid' => $id, 'nameeditaccount' => 'Sub Type Classic Keep', 'descriptioneditaccount' => '',
                'typeeditaccount' => $posted, 'currencyeditaccount' => 1, 'brancheditaccount' => $this->branch,
            ])->assertRedirect();

            $row = DB::table('tbl_account')->where('id', $id)->first();

            $this->assertSame(2, (int) $row->type, $posted);
            $this->assertSame($this->sub, (int) $row->parentcategory, $posted);
        }
    }

    public function test_the_classic_forms_name_the_type_of_each_sub_account(): void
    {
        $this->get('/viewaccounts')->assertOk()
            ->assertSee('value="2-'.$this->sub.'"', false)
            ->assertSee('Expense &gt; Sub Type Rent', false)
            ->assertSee("$('#typeaddsubaccount').val(type)", false);
    }
}
