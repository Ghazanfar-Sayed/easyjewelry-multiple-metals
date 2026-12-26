<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Support\AddAccountOption;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Add Account right from the account selects of the Cheque enter / edit forms (QuickBooks
 * "+ Add new"): the "+" of the Filament selects (AddAccountOption, with its hint) and the
 * "Add Account" button + hint of the Classic pages, both for roles with account.create only.
 *
 * The cheque gotcha: the Bank select (expense_account) lists bank-like accounts (type 1), a
 * line's Account (bank_account) the expense / income ones (type 2/3/4) — a created account must
 * land in the right type, branch and currency or the select would not list it. The edit page has
 * no branch field: the new account takes the cheque's own branch.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AddAccountOnChequeTest.php
 */
class AddAccountOnChequeTest extends TestCase
{
    use InsertsLegacyRows;

    private const CLASSIC_HINT = 'Not in the list? Click "Add Account" to add a new account right here.';

    private const CLASSIC_BUTTON = 'btn-xs float-right" data-toggle="modal" data-target="#addaccountmodal"';

    private int $branch;

    private int $bank;

    private int $expense;

    private int $cheque;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        config(['cache.default' => 'array']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'AAC Branch']);
        $this->bank = $this->row('tbl_account', ['name' => 'AAC Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->expense = $this->row('tbl_account', ['name' => 'AAC Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);

        $this->cheque = $this->row('tbl_expense_main', [
            'date' => '2026-01-10', 'taxtype' => 2, 'payment_mode' => 1, 'expense_account' => $this->bank,
            'party' => 0, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'AAC edit cheque',
            'subtotal' => 100, 'vat' => 0, 'total' => 100, 'creator' => 1, 'branch' => $this->branch,
        ]);
        $this->row('tbl_expense', [
            'expense_id' => $this->cheque, 'date' => '2026-01-10', 'memo' => 'rent', 'taxtype' => 2,
            'payment_mode' => 1, 'expense_account' => $this->bank, 'party' => 0, 'currency' => 1,
            'exchangerate' => 1, 'bank_account' => $this->expense, 'subtotal' => 100, 'vat' => 0,
            'total' => 100, 'vat_recoverable' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    /** The "+" of a select: the Bank one at the top of the form, a line's inside the lines repeater. */
    private function plus(string $field): TestAction
    {
        return TestAction::make('createOption')->schemaComponent($field);
    }

    private function newAccount(string $name): ?object
    {
        return DB::table('tbl_account')->where('name', $name)->where('branch', $this->branch)->first();
    }

    /** A role that may open the cheque forms (Classic + Filament), with or without account.create. */
    private function userAllowed(bool $accountCreate): User
    {
        $role = Role::create(['name' => 'AAC test role', 'allowedurls' => 'enterexpense.php,editexpense.php,viewexpenses.php,viewaccounts.php']);
        $permissions = ['cheque.view', 'cheque.create', 'cheque.edit'];
        if ($accountCreate) {
            $permissions[] = 'account.create';
        }
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }
        LegacyAccess::flush();

        return User::create([
            'username' => 'aac.test',
            'useremail' => 'aac.test@example.com',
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

    public function test_the_admin_sees_the_plus_and_the_hint_on_the_create_page(): void
    {
        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 100, 'vat_recoverable' => true]])
            ->assertSee(AddAccountOption::HINT)
            ->assertActionVisible($this->plus('expense_account'))
            ->assertActionVisible($this->plus('lines.l1.bank_account'));
    }

    /** The key of the first line of a form's lines repeater (the edit page re-keys the filled lines). */
    private function firstLineKey($page): string
    {
        return (string) array_key_first($page->get('data.lines'));
    }

    public function test_the_admin_sees_the_plus_and_the_hint_on_the_edit_page(): void
    {
        $page = Livewire::test(EditExpense::class, ['record' => $this->cheque]);
        $line = $this->firstLineKey($page);

        $page->assertSee(AddAccountOption::HINT)
            ->assertActionVisible($this->plus('expense_account'))
            ->assertActionVisible($this->plus("lines.{$line}.bank_account"));
    }

    public function test_the_bank_select_adds_a_bank_account_and_selects_it(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->callAction($this->plus('expense_account'), data: ['name' => 'AAC New Bank'])
            ->assertHasNoActionErrors();

        $account = $this->newAccount('AAC New Bank');
        $this->assertNotNull($account, 'the account was saved');
        $this->assertSame(1, (int) $account->type, 'the Bank select adds a type-1 account, not an expense / income (2, 3, 4) or a Shareholders one (11)');
        $this->assertSame(1, (int) $account->parentcategory, 'no detail type: the type itself');
        $this->assertSame($this->branch, (int) $account->branch);
        $this->assertSame(1, (int) $account->currency);

        $this->assertSame((int) $account->id, (int) $page->get('data.expense_account'), 'the new account is selected on the document');
    }

    public function test_a_line_select_adds_an_expense_account_and_selects_it(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->set('data.lines', ['l1' => ['bank_account' => null, 'memo' => 'rent', 'subtotal' => 100, 'vat_recoverable' => true]])
            ->callAction($this->plus('lines.l1.bank_account'), data: ['name' => 'AAC New Expense'])
            ->assertHasNoActionErrors();

        $account = $this->newAccount('AAC New Expense');
        $this->assertNotNull($account, 'the account was saved');
        $this->assertSame(2, (int) $account->type, 'a line select adds an expense / income account (type 2/3/4)');
        $this->assertSame($this->branch, (int) $account->branch);
        $this->assertSame(1, (int) $account->currency);

        $this->assertSame((int) $account->id, (int) $page->get('data.lines.l1.bank_account'), 'the new account is selected on the line');
    }

    public function test_a_posted_type_does_not_move_the_account_out_of_the_select(): void
    {
        // the Bank select adds a Bank or a Cash account: a crafted call posting another type is refused
        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->callAction($this->plus('expense_account'), data: ['name' => 'AAC Forged', 'type' => 4])
            ->assertHasActionErrors(['type']);

        $this->assertNull($this->newAccount('AAC Forged'));
    }

    public function test_the_edit_page_adds_accounts_to_the_cheques_own_branch(): void
    {
        // the edit form has no branch field: the new accounts take the cheque's branch and currency
        $page = Livewire::test(EditExpense::class, ['record' => $this->cheque]);
        $line = $this->firstLineKey($page);

        $page->callAction($this->plus('expense_account'), data: ['name' => 'AAC Edit Bank'])
            ->assertHasNoActionErrors()
            ->callAction($this->plus("lines.{$line}.bank_account"), data: ['name' => 'AAC Edit Expense'])
            ->assertHasNoActionErrors();

        $bank = $this->newAccount('AAC Edit Bank');
        $this->assertNotNull($bank, 'the bank account was saved');
        $this->assertSame(1, (int) $bank->type);
        $this->assertSame($this->branch, (int) $bank->branch);
        $this->assertSame(1, (int) $bank->currency);
        $this->assertSame((int) $bank->id, (int) $page->get('data.expense_account'));

        $expense = $this->newAccount('AAC Edit Expense');
        $this->assertNotNull($expense, 'the line account was saved');
        $this->assertSame(2, (int) $expense->type);
        $this->assertSame($this->branch, (int) $expense->branch);
        $this->assertSame(1, (int) $expense->currency);
        $this->assertSame((int) $expense->id, (int) $page->get("data.lines.{$line}.bank_account"));
    }

    public function test_a_duplicate_name_is_refused_on_the_name_field(): void
    {
        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->callAction($this->plus('expense_account'), data: ['name' => 'AAC Bank'])
            ->assertHasActionErrors(['name']);

        $this->assertSame(1, DB::table('tbl_account')->where('name', 'AAC Bank')->count(), 'no second account');
    }

    public function test_a_role_without_account_create_gets_neither(): void
    {
        $this->actingAs($this->userAllowed(false));

        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->assertDontSee(AddAccountOption::HINT)
            ->assertActionHidden($this->plus('expense_account'));

        $page = Livewire::test(EditExpense::class, ['record' => $this->cheque]);
        $line = $this->firstLineKey($page);

        $page->assertDontSee(AddAccountOption::HINT)
            ->assertActionHidden($this->plus('expense_account'))
            ->assertActionHidden($this->plus("lines.{$line}.bank_account"));
    }

    public function test_a_role_with_account_create_gets_both(): void
    {
        $this->actingAs($this->userAllowed(true));

        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->assertSee(AddAccountOption::HINT)
            ->assertActionVisible($this->plus('expense_account'));
    }

    // ------------------------------------------------------------------ Classic

    /** @return array<string> the Classic cheque pages, each with the Bank select and the new-row template */
    private function classicPages(): array
    {
        return [
            '/enterexpense?branch='.$this->branch,
            '/editexpense?id='.$this->cheque,
        ];
    }

    public function test_classic_pages_show_the_add_account_button_and_hint(): void
    {
        foreach ($this->classicPages() as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            // the Bank select and the new-row JS template each carry the button and the hint
            $this->assertSame(2, substr_count($html, self::CLASSIC_BUTTON), $url);
            $this->assertSame(2, substr_count($html, self::CLASSIC_HINT), $url);
            // the global Add Account modal it opens is on the page, the type preselected per select
            $this->assertStringContainsString('id="addaccountmodal"', $html, $url);
            $this->assertStringContainsString('data-account-type="1"', $html, $url);
            $this->assertStringContainsString('data-account-type="2"', $html, $url);
        }
    }

    public function test_classic_pages_hide_them_without_account_create(): void
    {
        $this->actingAs($this->userAllowed(false));

        foreach ($this->classicPages() as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee(self::CLASSIC_BUTTON, false)
                ->assertDontSee(self::CLASSIC_HINT, false);
        }
    }

    public function test_classic_pages_show_them_with_account_create(): void
    {
        $this->actingAs($this->userAllowed(true));

        foreach ($this->classicPages() as $url) {
            $this->get($url)->assertOk()
                ->assertSee(self::CLASSIC_BUTTON, false)
                ->assertSee(self::CLASSIC_HINT, false);
        }
    }
}
