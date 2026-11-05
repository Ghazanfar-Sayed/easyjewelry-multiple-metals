<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Models\Account;
use App\Models\User;
use App\Support\AccountTree;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * QuickBooks sub-accounts (tbl_account.parent_account): an account can be a sub-account of another
 * account of the same type and branch, at most Account::MAX_DEPTH levels deep, on both add / edit
 * forms. The Chart of Accounts lists every sub-account under its parent and adds "Total <parent>".
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SubAccountParentTest.php
 */
class SubAccountParentTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $otherBranch;

    private int $utilities;

    private int $electricity;

    private int $water;

    private int $meter;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        Account::flushTree();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Sub Parent Branch']);
        $this->otherBranch = $this->row('tbl_branch', ['name' => 'Sub Parent Other Branch']);

        // Utilities (0) > Electricity (100) > Shop Meter (20); Utilities > Water (30)
        $this->utilities = $this->expense('SubParent Utilities', 0, null);
        $this->electricity = $this->expense('SubParent Electricity', 100, '2026-02-01', $this->utilities);
        $this->water = $this->expense('SubParent Water', 30, '2026-01-15', $this->utilities);
        $this->meter = $this->expense('SubParent Shop Meter', 20, '2026-01-20', $this->electricity);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Account::flushTree();

        parent::tearDown();
    }

    private function expense(string $name, float $opening, ?string $date, int $parent = 0, ?int $branch = null): int
    {
        return $this->row('tbl_account', [
            'name' => $name, 'type' => 2, 'parentcategory' => 2, 'parent_account' => $parent, 'currency' => 1,
            'branch' => $branch ?? $this->branch, 'currency_opening_balance' => $opening,
            'opening_edit_date' => $date ?? '2026-01-01', 'opening_editor' => $opening ? 1 : 0,
        ]);
    }

    private function parentOf(int $id): int
    {
        return (int) DB::table('tbl_account')->where('id', $id)->value('parent_account');
    }

    public function test_the_full_name_and_depth_follow_the_parents(): void
    {
        $this->assertSame('SubParent Utilities:SubParent Electricity:SubParent Shop Meter', Account::fullName($this->meter));
        $this->assertSame(3, Account::depth($this->meter));
        $this->assertSame(['SubParent Electricity', 'SubParent Water', 'SubParent Shop Meter'], DB::table('tbl_account')
            ->whereIn('id', Account::descendantIds($this->utilities))->orderBy('id')->pluck('name')->all());
        $this->assertSame('Sub-account of SubParent Utilities:SubParent Electricity', Account::subAccountOf($this->meter));
        $this->assertNull(Account::subAccountOf($this->utilities));
    }

    public function test_the_parent_options_are_the_same_type_and_branch_and_never_its_own_sub_accounts(): void
    {
        $bank = $this->row('tbl_account', ['name' => 'SubParent Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $elsewhere = $this->expense('SubParent Elsewhere', 0, null, 0, $this->otherBranch);

        $options = Account::parentOptions(2, $this->branch);
        $this->assertArrayHasKey($this->meter, $options);
        $this->assertSame('SubParent Utilities:SubParent Electricity', $options[$this->electricity]);
        $this->assertArrayNotHasKey($bank, $options, 'another type');
        $this->assertArrayNotHasKey($elsewhere, $options, 'another branch');

        $forElectricity = Account::parentOptions(2, $this->branch, $this->electricity);
        $this->assertArrayHasKey($this->water, $forElectricity);
        $this->assertArrayNotHasKey($this->electricity, $forElectricity, 'itself');
        $this->assertArrayNotHasKey($this->meter, $forElectricity, 'its own sub-account');

        $this->assertSame([], Account::parentOptions(Account::SHAREHOLDERS, $this->branch));
    }

    public function test_sub_accounts_go_at_most_five_levels_deep(): void
    {
        $four = $this->expense('SubParent Level 4', 0, null, $this->meter);
        $five = $this->expense('SubParent Level 5', 0, null, $four);

        $options = Account::parentOptions(2, $this->branch);
        $this->assertArrayHasKey($four, $options);
        $this->assertArrayNotHasKey($five, $options, 'a sixth level is not offered');
        $this->assertNotNull(Account::parentError($five, 2, $this->branch));

        // moving Electricity (three levels with its sub-accounts) under Water would make six
        $this->assertArrayNotHasKey($this->water, Account::parentOptions(2, $this->branch, $this->electricity));
    }

    public function test_the_parent_must_fit(): void
    {
        $bank = $this->row('tbl_account', ['name' => 'SubParent Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->assertNull(Account::parentError(0, 2, $this->branch));
        $this->assertNull(Account::parentError($this->water, 2, $this->branch));
        $this->assertStringContainsString('same account type', Account::parentError($bank, 2, $this->branch));
        $this->assertStringContainsString('same branch', Account::parentError($this->water, 2, $this->otherBranch));
        $this->assertStringContainsString('itself', Account::parentError($this->meter, 2, $this->branch, $this->electricity));
        $this->assertStringContainsString('does not exist', Account::parentError(99999999, 2, $this->branch));
    }

    public function test_the_filament_form_saves_a_sub_account(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 2, 'name' => 'SubParent Gas', 'currency' => 1, 'branch' => $this->branch])
            ->set('data.is_subaccount', true)
            ->assertFormFieldIsVisible('parent_account')
            ->set('data.parent_account', $this->utilities)
            ->call('create')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_account')->where('name', 'SubParent Gas')->first();
        $this->assertSame($this->utilities, (int) $row->parent_account);
        $this->assertSame(2, (int) $row->type);
    }

    public function test_the_filament_form_needs_a_parent_and_refuses_one_of_another_type(): void
    {
        $bank = $this->row('tbl_account', ['name' => 'SubParent Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 2, 'name' => 'SubParent Gas', 'currency' => 1, 'branch' => $this->branch, 'is_subaccount' => true])
            ->call('create')
            ->assertHasFormErrors(['parent_account' => 'required']);

        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 2, 'name' => 'SubParent Gas', 'currency' => 1, 'branch' => $this->branch, 'is_subaccount' => true])
            ->set('data.parent_account', $bank)
            ->call('create')
            ->assertHasFormErrors(['parent_account']);

        $this->assertFalse(DB::table('tbl_account')->where('name', 'SubParent Gas')->exists());
    }

    public function test_a_plain_account_stays_top_level(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 2, 'name' => 'SubParent Plain', 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, (int) DB::table('tbl_account')->where('name', 'SubParent Plain')->value('parent_account'));
    }

    public function test_the_filament_edit_form_moves_and_releases_a_sub_account(): void
    {
        Livewire::test(EditAccount::class, ['record' => $this->meter])
            ->assertFormSet(['is_subaccount' => true, 'parent_account' => $this->electricity])
            ->set('data.parent_account', $this->water)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($this->water, $this->parentOf($this->meter));

        Livewire::test(EditAccount::class, ['record' => $this->meter])
            ->set('data.is_subaccount', false)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(0, $this->parentOf($this->meter));
    }

    public function test_the_filament_edit_form_refuses_its_own_sub_account_as_parent(): void
    {
        Livewire::test(EditAccount::class, ['record' => $this->electricity])
            ->set('data.parent_account', $this->meter)
            ->call('save')
            ->assertHasFormErrors(['parent_account']);

        $this->assertSame($this->utilities, $this->parentOf($this->electricity));
    }

    public function test_deleting_a_parent_moves_its_sub_accounts_up_one_level(): void
    {
        Account::query()->findOrFail($this->electricity)->delete();

        $this->assertSame($this->utilities, $this->parentOf($this->meter), 'to the deleted account\'s parent');
        $this->assertSame($this->utilities, $this->parentOf($this->water));
    }

    public function test_the_classic_delete_moves_its_sub_accounts_up_too(): void
    {
        $this->post('/ajax/ajaxdelete', ['id' => $this->utilities, 'type' => 13])->assertOk();

        $this->assertSame(0, $this->parentOf($this->electricity));
        $this->assertSame(0, $this->parentOf($this->water));
        $this->assertSame($this->electricity, $this->parentOf($this->meter));
    }

    public function test_the_classic_add_form_saves_a_sub_account_and_checks_the_parent(): void
    {
        $post = fn (array $extra) => $this->post('/modals/modaladdaccount', array_merge([
            'nameaddaccount' => 'SubParent Classic', 'typeaddaccount' => '2', 'descriptionaddaccount' => '',
            'currencyaddaccount' => 1, 'branchaddaccount' => $this->branch,
        ], $extra))->assertRedirect();

        $post(['issubaddaccount' => '1', 'parentaddaccount' => $this->water, 'branchaddaccount' => $this->otherBranch]);
        $this->assertFalse(DB::table('tbl_account')->where('name', 'SubParent Classic')->exists(), 'another branch');

        $post(['issubaddaccount' => '1', 'parentaddaccount' => '']);
        $this->assertFalse(DB::table('tbl_account')->where('name', 'SubParent Classic')->exists(), 'no parent chosen');

        $post(['issubaddaccount' => '1', 'parentaddaccount' => $this->water]);
        $this->assertSame($this->water, (int) DB::table('tbl_account')->where('name', 'SubParent Classic')->value('parent_account'));
    }

    public function test_the_classic_edit_form_moves_a_sub_account_and_keeps_it_without_the_field(): void
    {
        $post = fn (array $extra) => $this->post('/modals/modaleditaccount', array_merge([
            'editaccountid' => $this->meter, 'nameeditaccount' => 'SubParent Shop Meter', 'descriptioneditaccount' => '',
            'typeeditaccount' => '2', 'currencyeditaccount' => 1, 'brancheditaccount' => $this->branch,
        ], $extra))->assertRedirect();

        $post([]);
        $this->assertSame($this->electricity, $this->parentOf($this->meter), 'an older form keeps the parent');

        $post(['issubeditaccount' => '1', 'parenteditaccount' => $this->water]);
        $this->assertSame($this->water, $this->parentOf($this->meter));

        $post(['parenteditaccount' => '']);
        $this->assertSame(0, $this->parentOf($this->meter), 'unticked');
    }

    public function test_the_classic_edit_data_lists_the_parents_it_may_take(): void
    {
        $data = $this->get('/ajax/ajaxedit?id='.$this->electricity.'&type=13')->assertOk()->json();

        $ids = array_column($data['parentoptions'], 'id');
        $this->assertContains($this->water, $ids);
        $this->assertNotContains($this->meter, $ids);
        $this->assertSame($this->utilities, (int) $data['parent_account']);
    }

    public function test_the_classic_forms_offer_the_parents_and_show_where_a_sub_account_sits(): void
    {
        $this->get('/viewaccounts')->assertOk()
            ->assertSee('id="issubaddaccount"', false)
            ->assertSee('value="'.$this->utilities.'" data-type="2" data-branch="'.$this->branch.'"', false)
            ->assertSee('Sub-account of SubParent Utilities:SubParent Electricity');
    }

    /** @return list<string> the names of the report rows, tags stripped */
    private function chartNames(): array
    {
        BalanceCache::flush();

        return array_map(fn ($r) => trim(strip_tags((string) $r['name'])), (new ChartOfAccounts)->rows(null, '31/12/2026', false, 2));
    }

    public function test_the_chart_of_accounts_lists_sub_accounts_under_their_parent_with_its_total(): void
    {
        $rows = collect((new ChartOfAccounts)->rows(null, '31/12/2026', false, 2));
        $names = $this->chartNames();
        $at = fn (string $name) => array_search($name, $names, true);

        $ours = array_values(array_filter($names, fn ($n) => str_contains($n, 'SubParent')));
        $this->assertSame([
            'SubParent Utilities (AED)',
            'SubParent Electricity (AED)',
            'SubParent Shop Meter (AED)',
            'Total SubParent Utilities:SubParent Electricity',
            'SubParent Water (AED)',
            'Total SubParent Utilities',
        ], array_map(fn ($n) => str_replace('(د.إ)', '(AED)', $n), $ours));

        $total = $rows->first(fn ($r) => trim(strip_tags((string) $r['name'])) === 'Total SubParent Utilities');
        $this->assertStringContainsString('150.00', strip_tags((string) $total['balance']));
        $inner = $rows->first(fn ($r) => trim(strip_tags((string) $r['name'])) === 'Total SubParent Utilities:SubParent Electricity');
        $this->assertStringContainsString('120.00', strip_tags((string) $inner['balance']));

        // the indent grows with the level
        $meter = $rows->first(fn ($r) => ($r['_id'] ?? null) === $this->meter);
        $this->assertStringContainsString('padding-left:2.5rem', (string) $meter['name']);

        // the type total counts every account once
        $this->assertLessThan($at('Total Expense'), $at('Total SubParent Utilities'));
    }

    public function test_only_zero_balances_lists_no_headings_or_totals(): void
    {
        BalanceCache::flush();
        $names = array_map(fn ($r) => trim(strip_tags((string) $r['name'])), (new ChartOfAccounts)->rows(null, '31/12/2026', true, 2));

        $this->assertNotEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'SubParent Utilities')), 'its own balance is zero');
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'SubParent Electricity')));
        $this->assertEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'Total SubParent')));
    }

    public function test_the_classic_chart_of_accounts_shows_the_parent_total(): void
    {
        $this->get('/chartofaccounts?todate=31/12/2026&accounttype=2')->assertOk()
            ->assertSee('Total SubParent Utilities:SubParent Electricity')
            ->assertSee('Total SubParent Utilities')
            ->assertSee('Detail Type');
    }

    public function test_the_tree_survives_a_loop_of_parents(): void
    {
        $a = (object) ['id' => 1, 'type' => 2, 'parent_account' => 2];
        $b = (object) ['id' => 2, 'type' => 2, 'parent_account' => 1];

        $rows = AccountTree::rows([$a, $b], fn () => true, fn () => 1.0);

        $this->assertCount(2, array_filter($rows, fn ($r) => $r['kind'] === 'account'), 'each account once');
    }
}
