<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AssetsAndLiabilities;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\CompanyBalanceSheet;
use App\Filament\Pages\Reports\DashboardTest\BankAccounts;
use App\Filament\Pages\Reports\ProfitAndLossSheet;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Models\Account;
use App\Models\SubAccount;
use App\Models\User;
use App\Services\FinancialStatementsService;
use App\Services\HomeDashboard;
use App\Services\OpeningBalances;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Cash account type (tbl_account.type 12): it can be chosen when an account is added, it can be
 * paid from and into like a bank account, and no figure made of the bank accounts leaves it out.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/CashAccountTypeTest.php
 */
class CashAccountTypeTest extends TestCase
{
    use InsertsLegacyRows;

    private const CASH_OPENING = 7300.0;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        config(['legacy.branch_limit' => 100]); // Housekeeping deletes branches beyond the licence limit
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1, 'amount_accuracy' => 2]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Cash Type Branch']);
        $this->account('Cash Type Bank', Account::BANK, 1000);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        LegacyAccess::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function account(string $name, int $type, float $opening = 0): int
    {
        BalanceCache::flush();

        return $this->row('tbl_account', [
            'name' => $name, 'type' => $type, 'parentcategory' => $type, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => $opening, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01',
        ]);
    }

    private function saved(string $name): ?object
    {
        return DB::table('tbl_account')->where('name', $name)->where('branch', $this->branch)->first();
    }

    /** The first number of a printed figure. */
    private function number(mixed $printed): float
    {
        preg_match('/-?[\d,]+(\.\d+)?/', strip_tags((string) $printed), $m);

        return (float) str_replace(',', '', $m[0] ?? '0');
    }

    // ------------------------------------------------------------------ adding an account

    public function test_the_panel_adds_a_cash_account(): void
    {
        $this->assertSame([Account::BANK => 'Bank', Account::CASH => 'Cash'], array_slice(AccountResource::typeOptions(), 0, 2, true));

        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => Account::CASH, 'name' => 'Petty Cash', 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasNoFormErrors();

        $account = $this->saved('Petty Cash');
        $this->assertSame(Account::CASH, (int) $account->type);
        $this->assertSame(Account::CASH, (int) $account->parentcategory);
        $this->assertSame('Cash', AccountResource::typePath(Account::findOrFail($account->id)));
    }

    public function test_the_classic_pop_up_offers_and_adds_a_cash_account(): void
    {
        $this->get('/viewaccounts')->assertOk()->assertSee('<option value="12">Cash</option>', false);

        $this->from('/viewaccounts')->post('/modals/modaladdaccount', [
            'saveaddaccount' => 'saveaddaccount', 'typeaddaccount' => '12', 'nameaddaccount' => 'Shop Till',
            'descriptionaddaccount' => '', 'currencyaddaccount' => 1, 'branchaddaccount' => $this->branch,
        ])->assertRedirect();

        $this->assertSame(Account::CASH, (int) $this->saved('Shop Till')?->type);

        $row = collect($this->get('/viewaccounts')->assertOk()->viewData('rows'))->first(fn ($r) => $r['account']->name === 'Shop Till');
        $this->assertSame('Cash', $row['type']);
    }

    public function test_a_detail_type_can_be_a_cash_one(): void
    {
        $detail = SubAccount::addInline('Safe boxes', Account::CASH);

        $this->assertIsInt($detail);
        $this->assertNull(Account::detailTypeError(Account::CASH, $detail));
        $this->assertNotNull(Account::detailTypeError(Account::BANK, $detail), 'a bank account cannot take a cash detail type');
    }

    public function test_the_bank_select_of_a_cheque_can_add_a_cash_account(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExpense::class)
            ->callAction(TestAction::make('createOption')->schemaComponent('expense_account'), data: ['name' => 'Cheque Cash', 'type' => Account::CASH])
            ->assertHasNoActionErrors();

        $account = $this->saved('Cheque Cash');
        $this->assertSame(Account::CASH, (int) $account->type);
        $this->assertSame(Account::CASH, (int) $account->parentcategory);
        $this->assertSame((int) $account->id, (int) $page->get('data.expense_account'), 'the new account is selected on the cheque');
    }

    // ------------------------------------------------------------------ using it

    public function test_a_cash_account_can_be_paid_from_like_a_bank(): void
    {
        $cash = $this->account('Till One', Account::CASH);

        $this->assertStringContainsString('value="'.$cash.'"', fetchselectaccount($this->branch, 1));
        $this->assertStringContainsString('Cash > Till One', fetchselectaccount($this->branch, 1));
        $this->assertStringNotContainsString('value="'.$cash.'"', fetchselectaccount($this->branch, 2), 'not an expense / income account');

        $this->assertContains($cash, array_column($this->post('/ajax/ajaxgetbank', ['currency' => 1, 'branch' => $this->branch])->json(), 'id'));
    }

    // ------------------------------------------------------------------ the reports

    public function test_no_bank_figure_leaves_the_cash_account_out(): void
    {
        $figures = function (): array {
            BalanceCache::flush();
            $sheet = collect((new BalanceSheet)->build(null, null))->keyBy(fn ($r) => strip_tags((string) $r['type']));
            $line = fn (array $report) => $this->number(collect($report['rows'])->first(fn ($r) => strip_tags((string) $r['type']) === 'Account Balance')['currency']);
            $classic = fn (string $url) => (float) collect($this->get($url)->assertOk()->viewData('rows'))->firstWhere('type', 'Account Balance')['currencyamount'];

            return [
                'panel Balance Sheet, Bank Balance' => $this->number($sheet['Bank Balance']['currency']),
                'panel Balance Sheet, Cash Balance' => $this->number($sheet['Cash Balance']['currency']),
                'classic Balance Sheet, Cash' => (float) collect($this->get('/balancesheet1')->assertOk()->assertSee('Cash Balance')->viewData('accountgroups'))->firstWhere('label', 'Cash')['currencybalance'],
                'panel Company Balance Sheet' => $line((new CompanyBalanceSheet)->build(null, null, $this->branch)),
                'panel Metal & Currency Position' => $line((new ProfitAndLossSheet)->build(null, null, $this->branch)),
                'classic Company Balance Sheet' => $classic('/companybalancesheet'),
                'classic Metal & Currency Position' => $classic('/profitandlosssheet'),
                'Insights, Cash & bank' => (new HomeDashboard)->cashAndBank($this->branch)['total'],
                'dashboard, Bank Accounts' => $this->number(collect(BankAccounts::rows())->last()['balance']),
            ];
        };

        $before = $figures();
        $this->account('Main Safe', Account::CASH, self::CASH_OPENING);
        $after = $figures();

        foreach ($after as $name => $amount) {
            $moved = $name === 'panel Balance Sheet, Bank Balance' ? 0.0 : self::CASH_OPENING;
            $this->assertEqualsWithDelta($moved, $amount - $before[$name], 0.01, $name);
        }
    }

    public function test_the_statements_treat_cash_as_cash(): void
    {
        $cash = $this->account('Main Safe', Account::CASH, self::CASH_OPENING);

        $tb = (new TrialBalanceService)->build(null, null, $this->branch);
        $this->assertTrue($tb['balanced']);
        $labels = array_column($tb['rows'], 'label');
        $this->assertSame(array_search('Cash Type Bank', $labels, true) + 1, array_search('Main Safe', $labels, true), 'right after the bank accounts');

        $statements = app(FinancialStatementsService::class)->build('2026-02-01', '2026-03-31', $this->branch);
        $this->assertTrue($statements['cash_flow']['reconciled']);
        $this->assertContains('account:'.$cash, array_column($statements['cash_flow']['cash_accounts'], 'key'));
        $this->assertEqualsWithDelta(self::CASH_OPENING + 1000, $statements['cash_flow']['cash_end']['amount'], 0.01);

        $this->assertSame('bank', OpeningBalances::accountCategory(Account::CASH));
        $this->assertSame('Cash', OpeningBalances::accountTypeLabel(Account::CASH));
    }

    public function test_the_chart_of_accounts_has_a_cash_section_after_the_bank_one(): void
    {
        $cash = $this->account('Main Safe', Account::CASH, self::CASH_OPENING);
        $this->account('Chart Expense', 2, 5);

        $names = fn (array $rows) => array_map(fn ($r) => strip_tags((string) $r['name']), $rows);
        $all = $names((new ChartOfAccounts)->rows(null, null, false));
        $total = fn (string $type) => array_search('Total '.$type, $all, true);
        $this->assertLessThan($total('Cash'), $total('Bank'));
        $this->assertLessThan($total('Expense'), $total('Cash'));

        $ids = fn (string $type) => array_column((new ChartOfAccounts)->rows(null, null, false, $type), '_id');
        $this->assertContains($cash, $ids((string) Account::CASH));
        $this->assertNotContains($cash, $ids((string) Account::BANK));
        $this->assertContains($cash, $ids(Account::CHART_MONEY));
        $this->assertSame([], $ids(Account::CHART_VAT));

        $classic = implode('', $this->get('/chartofaccounts?accounttype=money')->assertOk()->assertSee('<option value="money" selected', false)->viewData('rows'));
        $this->assertStringContainsString('Main Safe', $classic);
        $this->assertStringContainsString('Cash Type Bank', $classic);
        $this->assertStringNotContainsString('Chart Expense', $classic);
    }

    public function test_the_lists_name_the_type_and_do_not_repeat_the_row_above(): void
    {
        // the legacy pages keep the label of the row before for a type they do not know
        $this->account('A Loan', 9, 10);
        $this->account('Main Safe', Account::CASH, self::CASH_OPENING);

        foreach (['/accountbalances', '/accountopenings', '/assetsandliabilities'] as $url) {
            $response = $this->get($url)->assertOk();
            $rows = collect($response->viewData($url === '/assetsandliabilities' ? 'assetrows' : 'rows'));
            $row = $rows->first(fn ($r) => str_contains((string) json_encode($r), 'Main Safe'));
            $this->assertSame('Cash', $row['type'], $url);
        }

        $asset = collect((new AssetsAndLiabilities)->build(null, null)['assetrows'])->first(fn ($r) => str_contains((string) $r[2], 'Main Safe'));
        $this->assertSame('Cash', $asset[0]);
    }
}
