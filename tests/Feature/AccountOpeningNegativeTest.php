<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Models\Account;
use App\Models\User;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * An account opening balance is signed: positive is a debit (money in the account), negative a
 * credit (an overdraft, or money owed such as VAT). Both forms accept a negative amount and every
 * report that reads the opening keeps its sign.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AccountOpeningNegativeTest.php
 */
class AccountOpeningNegativeTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $account;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Negative Opening Branch']);
        $this->account = $this->row('tbl_account', [
            'name' => 'Negative Opening Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
        ]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    private function opening(float $amount): void
    {
        DB::table('tbl_account')->where('id', $this->account)->update([
            'currency_opening_balance' => $amount, 'opening_editor' => $this->admin->userid, 'opening_edit_date' => '2026-02-01',
        ]);
    }

    public function test_the_filament_form_saves_a_negative_opening(): void
    {
        Livewire::test(ListAccounts::class)
            ->callTableAction('opening', Account::query()->findOrFail($this->account), data: ['currency_opening_balance' => -1500.25, 'currency' => 1])
            ->assertHasNoTableActionErrors();

        $row = DB::table('tbl_account')->where('id', $this->account)->first();

        $this->assertEqualsWithDelta(-1500.25, $row->currency_opening_balance, 0.001);
        $this->assertSame((int) $this->admin->userid, (int) $row->opening_editor);
        $this->assertTrue(DB::table('tbl_account_opening_audit')->where('account_id', $this->account)->exists());
    }

    public function test_the_classic_form_saves_a_negative_opening(): void
    {
        $this->post('/modals/modaleditaccountopening', [
            'saveeditaccountopening' => '1', 'editaccountopeningid' => $this->account,
            // AutoNumeric's unformatOnSubmit posts the plain signed number
            'currencyopeningbalance_ao' => '-1500.25', 'currencyaccountopening_ao' => 1,
        ])->assertRedirect();

        $this->assertEqualsWithDelta(-1500.25, DB::table('tbl_account')->where('id', $this->account)->value('currency_opening_balance'), 0.001);
    }

    public function test_the_classic_form_has_no_lower_limit_on_the_amount(): void
    {
        $html = (string) $this->get('/accountopenings')->assertOk()->getContent();

        $call = strpos($html, 'AutoNumeric.multiple("#currencyopeningbalance_ao"');
        $this->assertNotFalse($call);

        // the options of this field only: other forms on the page have limits of their own
        $this->assertStringNotContainsString('minimumValue', substr($html, max(0, $call - 300), 300));
    }

    /** Bound through the table: a button bound directly works only on the rows of the table's first page. */
    public function test_the_edit_button_works_on_every_page_of_the_table(): void
    {
        $this->get('/accountopenings')
            ->assertOk()
            ->assertSee("$('#table').on('click','.btneditaccountopening'", false)
            ->assertDontSee("$('.btneditaccountopening').on('click'", false)
            ->assertSee('Edit Account Opening');
    }

    public function test_both_openings_pages_show_it_negative(): void
    {
        $this->opening(-1500.25);

        $row = collect(AccountOpenings::build())->firstWhere('_id', $this->account);

        $this->assertStringContainsString('-1,500.25', (string) $row['currency_balance']);

        $this->get('/accountopenings')->assertOk()->assertSee('-1,500.25');
    }

    public function test_the_balance_starts_negative_and_movements_add_to_it(): void
    {
        $this->opening(-1500);

        $this->assertEqualsWithDelta(-1500, fetchaccountbal($this->account)[1], 0.001);

        $this->row('tbl_transaction_currency', ['date' => '2026-03-01', 'type' => 2, 'bank_account' => $this->account, 'amount' => 400, 'branch' => $this->branch, 'currency' => 1]);

        $this->assertEqualsWithDelta(-1100, fetchaccountbal($this->account)[1], 0.001);
    }

    public function test_the_statement_opens_on_the_credit_side(): void
    {
        $this->opening(-1500);

        $statement = AccountStatement::build($this->account, null, null);

        $this->assertEqualsWithDelta(1500, $statement['opening']['currency_credit'], 0.001);
        $this->assertEqualsWithDelta(0, $statement['opening']['currency_debit'], 0.001);
        $this->assertEqualsWithDelta(-1500, $statement['opening']['currency_balance'], 0.001);
    }

    public function test_the_trial_balance_shows_it_as_a_credit_and_still_balances(): void
    {
        $this->opening(-1500);

        $report = (new TrialBalanceService)->build(null, null, $this->branch);
        $line = collect($report['rows'])->first(fn ($r) => ($r['label'] ?? '') === 'Negative Opening Bank');

        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta(1500, $line['credit'], 0.001);
    }
}
