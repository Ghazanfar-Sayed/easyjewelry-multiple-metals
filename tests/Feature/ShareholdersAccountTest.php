<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Filament\Pages\Reports\AccountBalances;
use App\Filament\Pages\Reports\AssetsAndLiabilities;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Accounts\Tables\AccountsTable;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\TransactionMath;
use App\Http\Middleware\Housekeeping;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Every branch has a Shareholders account: the total of its partner parties, the way a receivables
 * account is the total of its customers. It holds nothing itself, so no report may count the
 * partners twice, and the partners keep their metal, money, statements and openings.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ShareholdersAccountTest.php
 */
class ShareholdersAccountTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $account;

    private int $partner;

    private int $secondPartner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Account Test Branch']);
        Party::ensureShareholders();

        $this->account = (int) DB::table('tbl_account')->where('branch', $this->branch)->where('type', Account::SHAREHOLDERS)->value('id');

        // a credit of 1,000 AED and 50 g on the default partner, a debit of 200 AED on a second one
        $this->partner = (int) Party::defaultShareholder($this->branch);
        DB::table('tbl_party')->where('id', $this->partner)->update([
            'currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 0, 'metal_opening_balance' => 50, 'metal_opening_creditdebit' => 0,
        ]);
        $this->secondPartner = $this->row('tbl_party', [
            'party_name' => 'Second Partner', 'type' => PartyType::PARTNERS, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501230001',
            'currency_opening_balance' => 200, 'currency_opening_creditdebit' => 1,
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

    private function customer(float $credit): int
    {
        return $this->row('tbl_party', [
            'party_name' => 'A Customer', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501230002',
            'currency_opening_balance' => $credit, 'currency_opening_creditdebit' => 0,
        ]);
    }

    // ------------------------------------------------------------------ the account

    public function test_every_branch_has_one(): void
    {
        $row = DB::table('tbl_account')->where('id', $this->account)->first();

        $this->assertSame(Account::SHAREHOLDERS_NAME, $row->name);
        $this->assertSame(Account::SHAREHOLDERS, (int) $row->parentcategory);
        $this->assertSame("Shareholders' Equity", accounttypename($row->type));

        foreach (DB::table('tbl_branch')->pluck('id') as $branch) {
            $this->assertSame(1, DB::table('tbl_account')->where('branch', $branch)->where('type', Account::SHAREHOLDERS)->count());
        }
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $before = DB::table('tbl_account')->count();

        Party::ensureShareholders();

        $this->assertSame($before, DB::table('tbl_account')->count());
    }

    public function test_a_new_default_partner_party_is_named_after_its_branch(): void
    {
        $this->assertSame('Shareholders - Account Test Branch', DB::table('tbl_party')->where('id', $this->partner)->value('party_name'));
    }

    public function test_its_balance_is_the_total_of_the_partners_of_its_branch(): void
    {
        $this->customer(5000);

        $this->assertEqualsWithDelta(-800, fetchaccountbal($this->account)[1], 0.001);
    }

    public function test_a_foreign_currency_partner_counts_at_its_rate(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'SHUSD', 'exchange_rate' => 3.5, 'primary_currency' => 0]);
        $this->row('tbl_party', [
            'party_name' => 'USD Partner', 'type' => PartyType::PARTNERS, 'branch' => $this->branch, 'currency' => $usd, 'contact_number' => '0501230003',
            'currency_opening_balance' => 100, 'currency_opening_creditdebit' => 0,
        ]);

        $this->assertEqualsWithDelta(-800 - 350, fetchaccountbal($this->account)[1], 0.001);
    }

    public function test_it_follows_what_the_partners_do(): void
    {
        $this->row('tbl_transaction_currency', ['date' => '2026-03-01', 'type' => 1, 'party' => $this->partner, 'bank_account' => 0, 'amount' => 300, 'branch' => $this->branch, 'currency' => 1]);

        $this->assertEqualsWithDelta(-500, fetchaccountbal($this->account)[1], 0.001);

        // to a date before it: the opening alone; from a date: what moved since, without the opening
        $this->assertEqualsWithDelta(-800, fetchaccountbal($this->account, null, '2026-02-28')[1], 0.001);
        $this->assertEqualsWithDelta(300, fetchaccountbal($this->account, '2026-02-01', '2026-12-31')[1], 0.001);
    }

    public function test_another_branch_counts_only_its_own_partners(): void
    {
        $other = $this->row('tbl_branch', ['name' => 'Other Account Branch']);
        Party::ensureShareholders();

        $account = (int) DB::table('tbl_account')->where('branch', $other)->where('type', Account::SHAREHOLDERS)->value('id');

        $this->assertEqualsWithDelta(0, fetchaccountbal($account)[1], 0.001);
    }

    // ------------------------------------------------------------------ editable, not deletable

    public function test_it_cannot_be_deleted(): void
    {
        Account::query()->findOrFail($this->account)->delete();

        $this->assertTrue(DB::table('tbl_account')->where('id', $this->account)->exists());

        $this->post('/ajax/ajaxdelete', ['id' => $this->account, 'type' => 13])->assertForbidden();

        $this->assertTrue(DB::table('tbl_account')->where('id', $this->account)->exists());
    }

    public function test_an_ordinary_account_still_deletes(): void
    {
        $id = $this->row('tbl_account', ['name' => 'Ordinary', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->post('/ajax/ajaxdelete', ['id' => $id, 'type' => 13])->assertSuccessful();

        $this->assertFalse(DB::table('tbl_account')->where('id', $id)->exists());
    }

    public function test_the_filament_screens_disable_delete_and_hide_the_opening(): void
    {
        $account = Account::query()->findOrFail($this->account);

        Livewire::test(EditAccount::class, ['record' => $this->account])
            ->assertActionDisabled('delete')
            ->assertActionHidden('opening');

        Livewire::test(ListAccounts::class)
            ->assertTableActionDisabled('delete', $account)
            ->assertTableActionHidden('opening', $account);
    }

    public function test_the_filament_form_renames_it_and_keeps_the_rest(): void
    {
        Livewire::test(EditAccount::class, ['record' => $this->account])
            ->assertFormFieldIsDisabled('type')
            ->fillForm(['name' => 'Owners'])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_account')->where('id', $this->account)->first();

        $this->assertSame('Owners', $row->name);
        $this->assertSame(Account::SHAREHOLDERS, (int) $row->type);
        $this->assertSame($this->branch, (int) $row->branch);
    }

    public function test_the_classic_form_renames_it_and_keeps_the_rest(): void
    {
        $this->post('/modals/modaleditaccount', [
            'editaccountid' => $this->account, 'nameeditaccount' => 'Owners', 'descriptioneditaccount' => 'New words',
            'typeeditaccount' => '1', 'currencyeditaccount' => '2', 'brancheditaccount' => '1',
        ])->assertRedirect();

        $row = DB::table('tbl_account')->where('id', $this->account)->first();

        $this->assertSame('Owners', $row->name);
        $this->assertSame('New words', $row->description);
        $this->assertSame(Account::SHAREHOLDERS, (int) $row->type);
        $this->assertSame(1, (int) $row->currency);
        $this->assertSame($this->branch, (int) $row->branch);
    }

    public function test_the_classic_forms_never_make_another_one(): void
    {
        $before = DB::table('tbl_account')->count();

        $this->post('/modals/modaladdaccount', [
            'typeaddaccount' => '11', 'nameaddaccount' => 'Second', 'descriptionaddaccount' => '', 'currencyaddaccount' => 1, 'branchaddaccount' => $this->branch,
        ])->assertRedirect();

        $this->assertSame($before, DB::table('tbl_account')->count());

        $id = $this->row('tbl_account', ['name' => 'Ordinary', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->post('/modals/modaleditaccount', [
            'editaccountid' => $id, 'nameeditaccount' => 'Ordinary', 'typeeditaccount' => '11', 'currencyeditaccount' => 1, 'brancheditaccount' => $this->branch,
        ])->assertRedirect();

        $this->assertSame(1, (int) DB::table('tbl_account')->where('id', $id)->value('type'));
    }

    public function test_it_takes_no_opening(): void
    {
        $this->post('/modals/modaleditaccountopening', [
            'editaccountopeningid' => $this->account, 'currencyopeningbalance_ao' => '-5000', 'currencyaccountopening_ao' => 1,
        ])->assertRedirect();

        $this->assertEqualsWithDelta(0, DB::table('tbl_account')->where('id', $this->account)->value('currency_opening_balance'), 0.001);

        $this->assertNull(collect(AccountOpenings::build())->firstWhere('_id', $this->account));
    }

    public function test_it_is_in_no_picker(): void
    {
        $ordinary = $this->row('tbl_account', ['name' => 'Ordinary', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->assertArrayHasKey($ordinary, LegacyOptions::bankAccounts($this->branch));
        $this->assertArrayNotHasKey($this->account, LegacyOptions::bankAccounts($this->branch));
        $this->assertArrayHasKey($ordinary, TransactionMath::accountOptions($this->branch));
        $this->assertArrayNotHasKey($this->account, TransactionMath::accountOptions($this->branch));
        $this->assertStringContainsString('value="'.$ordinary.'"', fetchselectaccount($this->branch, 1));
        $this->assertStringNotContainsString('value="'.$this->account.'"', fetchselectaccount($this->branch, 1));
        $this->assertStringNotContainsString('value="'.$this->account.'"', fetchselectaccount($this->branch, 2));
    }

    public function test_the_list_shows_it_and_its_total(): void
    {
        // the Edit Account popup on every page names the type too, so read the rows themselves
        $row = collect($this->get('/viewaccounts')->assertOk()->viewData('rows'))
            ->first(fn (array $r) => (int) $r['account']->id === $this->account);

        $this->assertSame("Shareholders' Equity", $row['type']);
        $this->assertSame('disabled', $row['disabled']);

        Livewire::test(ListAccounts::class)->assertCanSeeTableRecords([Account::query()->findOrFail($this->account)]);
    }

    public function test_its_statement_leads_to_the_balance_sheet(): void
    {
        $this->get('/accountstatement?id='.$this->account)->assertRedirect(url('/balancesheet1'));
    }

    // ------------------------------------------------------------------ never counted twice

    public function test_the_balance_sheet_total_does_not_change(): void
    {
        $with = (new BalanceSheet)->build(null, null);

        DB::table('tbl_account')->where('type', Account::SHAREHOLDERS)->delete();
        BalanceCache::flush();

        $this->assertSame(end($with)[BalanceSheet::metalKey(Metal::GOLD)], ($without = (new BalanceSheet)->build(null, null))[array_key_last($without)][BalanceSheet::metalKey(Metal::GOLD)]);
        $this->assertSame(end($with)['currency'], $without[array_key_last($without)]['currency']);
    }

    public function test_the_balance_sheet_labels_the_partners_total_shareholders(): void
    {
        DB::table('tbl_account')->where('type', Account::SHAREHOLDERS)->update(['name' => 'Owners']);

        $rows = (new BalanceSheet)->build(null, null);
        $total = collect($rows)->first(fn ($r) => ! empty($r['total']));

        $this->assertStringContainsString('Owners', (string) $total['type']);

        // ... with each partner still listed above it
        $this->assertNotNull(collect($rows)->first(fn ($r) => str_contains((string) $r['type'], 'Second Partner')));
    }

    public function test_the_classic_balance_sheets_label_it_too(): void
    {
        DB::table('tbl_account')->where('type', Account::SHAREHOLDERS)->update(['name' => 'Owners']);

        $this->get('/balancesheet1')->assertOk()->assertSee('Owners')->assertSee('Second Partner');
        $this->get('/balancesheet')->assertOk()->assertSee('Owners')->assertSee('Second Partner');
    }

    public function test_the_trial_balance_has_one_line_and_still_balances(): void
    {
        $report = (new TrialBalanceService)->build(null, null, $this->branch);

        $labels = array_column($report['rows'], 'label');
        $line = collect($report['rows'])->firstWhere('label', Account::SHAREHOLDERS_NAME);

        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta(800, $line['credit'], 0.001);
        $this->assertSame(1, count(array_keys($labels, Account::SHAREHOLDERS_NAME, true)));
        $this->assertNotContains('Second Partner', $labels);
    }

    public function test_the_trial_balance_lists_each_partner_on_request(): void
    {
        $report = (new TrialBalanceService)->build(null, null, $this->branch, true);

        $labels = array_column($report['rows'], 'label');

        $this->assertTrue($report['balanced']);
        $this->assertContains('Second Partner', $labels);
        $this->assertNotContains(Account::SHAREHOLDERS_NAME, $labels);
    }

    public function test_the_chart_of_accounts_moves_the_partners_out_of_party_balance(): void
    {
        $party = function (): float {
            BalanceCache::flush();
            $row = collect((new ChartOfAccounts)->rows(null, null, false))->first(fn ($r) => str_contains((string) ($r['name'] ?? ''), 'Party Balance (AED)'));

            return (float) str_replace([',', ' ', 'AED'], '', strip_tags((string) $row['balance']));
        };

        $before = $party();
        $this->customer(70);

        // a customer moves the Party Balance; the partners above are not in it
        $this->assertEqualsWithDelta(-70, $party() - $before, 0.01);

        $expected = 0.0;
        foreach (DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get(['id', 'currency']) as $row) {
            $expected += (float) fetchpartbal($row->id)[2] * (float) DB::table('tbl_currency')->where('id', $row->currency)->value('exchange_rate');
        }
        $this->assertEqualsWithDelta($expected, $party(), 0.01);

        $rows = (new ChartOfAccounts)->rows(null, null, false);
        $shareholders = collect($rows)->first(fn ($r) => (int) ($r['_id'] ?? 0) === $this->account);

        $this->assertNotNull($shareholders, 'the Shareholders account is on the chart');
        $this->assertStringStartsWith('800.00', strip_tags((string) $shareholders['balance']));
        $this->assertFalse($shareholders['balance_negative']);
    }

    public function test_the_classic_chart_of_accounts_shows_it(): void
    {
        $this->get('/chartofaccounts')->assertOk()
            ->assertSee("<td><b>Shareholders' Equity</b></td>", false)
            ->assertSee('800.00')
            ->assertDontSee('-800.00');
    }

    public function test_account_balances_lists_it(): void
    {
        $row = collect(AccountBalances::rows(null, null, false))->first(fn ($r) => (int) ($r['_id'] ?? 0) === $this->account);

        $this->assertNotNull($row);
        $this->assertStringStartsWith('800.00', strip_tags((string) $row['balance']));

        $classic = collect($this->get('/accountbalances')->assertOk()->viewData('rows'))
            ->first(fn (array $r) => (int) $r['row']->id === $this->account);

        $this->assertSame("Shareholders' Equity", $classic['type']);
        $this->assertEqualsWithDelta(800, $classic['balance'], 0.001);
    }

    // ------------------------------------------------------------------ capital on the reports

    /** The number in a report's figure, without its markup and thousands separators. */
    private function figure(?string $value): float
    {
        return (float) preg_replace('/[^0-9.\-]/', '', strip_tags(html_entity_decode((string) $value)));
    }

    /** Every party's money balance in the base currency, as the Assets & Liabilities page converts it. */
    private function ledgerMoney(bool $partners): float
    {
        $accuracy = (int) cfg('amount_accuracy');
        $query = DB::table('tbl_party');
        $partners ? $query->whereIn('type', PartyType::partnerIds()) : $query->whereNotIn('type', PartyType::partnerIds());

        return (float) $query->get(['id', 'currency'])->sum(
            fn ($row) => (float) fetchpartbal($row->id)[2] * (float) number_format((float) fetchcurrencyexchangerate($row->currency), $accuracy)
        );
    }

    public function test_capital_never_prints_a_negative_zero(): void
    {
        $this->assertSame('0.00', number_format(Account::capital(0.0), 2));
        $this->assertSame('0.00', number_format(Account::capital(-0.0), 2));
        $this->assertSame('1,000.00', number_format(Account::capital(-1000.0), 2));
        $this->assertSame('-200.00', number_format(Account::capital(200.0), 2));
    }

    public function test_assets_and_liabilities_keeps_capital_out_of_the_liabilities(): void
    {
        $this->customer(70);
        BalanceCache::flush();

        $report = (new AssetsAndLiabilities)->build(null, null);

        $partyBalance = collect($report['liabilityrows'])->first(fn (array $r) => $r[0] === 'Party Balance');
        $this->assertEqualsWithDelta($this->ledgerMoney(false), $this->figure($partyBalance[3]), 0.01);
        $this->assertEqualsWithDelta(-$this->ledgerMoney(true), $this->figure($report['totalcapital']), 0.01);

        // a partner's credit is positive capital, a partner's debit a shortfall
        $rows = collect($report['capitalrows'])->keyBy(fn (array $r) => (int) $r[1]);
        $this->assertSame(1000.0, $this->figure($rows[$this->partner][3]));
        $this->assertSame(-200.0, $this->figure($rows[$this->secondPartner][3]));

        // ... and the Company Balance total is what the company has and owes, without it
        $company = collect($report['companyrows'])->keyBy(fn (array $r) => $r[2]);
        $this->assertEqualsWithDelta(
            $this->figure($report['totalassets']) + $this->figure($report['totalliabilities']) + $this->figure($company['Expenses'][3]),
            $this->figure($company['Total'][3]),
            0.01
        );
    }

    public function test_the_classic_assets_and_liabilities_keeps_capital_out_too(): void
    {
        $this->customer(70);
        BalanceCache::flush();

        $response = $this->get('/assetsandliabilities')->assertOk()->assertSee('<b>Capital</b>', false)->assertSee('id="tablecapital"', false);

        $this->assertEqualsWithDelta(-$this->ledgerMoney(true), $response->viewData('totalcapital'), 0.01);
        $this->assertEqualsWithDelta($this->ledgerMoney(false), $this->figure($response->viewData('liabilityrows')[0]['balance']), 0.01);

        $rows = collect($response->viewData('capitalrows'))->keyBy(fn (array $r) => (int) $r['id']);
        $this->assertSame(1000.0, $this->figure($rows[$this->partner]['balance']));
        $this->assertSame(-200.0, $this->figure($rows[$this->secondPartner]['balance']));
    }

    public function test_the_filament_assets_and_liabilities_page_has_the_capital_section(): void
    {
        $this->get('/admin/reports/assets-and-liabilities')->assertOk()->assertSee('Capital')->assertSee('Second Partner');
    }

    public function test_the_balance_sheet_prints_capital_positive_and_shows_the_difference(): void
    {
        $rows = (new BalanceSheet)->build(null, null);

        $row = fn (string $name) => collect($rows)->first(fn ($r) => str_contains((string) $r['type'], $name));
        $this->assertNotNull(collect($rows)->first(fn ($r) => $r['section'] && str_contains((string) $r['type'], 'Capital (Partners')));
        $this->assertNotNull(collect($rows)->first(fn ($r) => $r['section'] && $r['type'] === 'Difference'));

        $this->assertSame(-200.0, $this->figure($row('Second Partner')['currency']));

        // the partners' total is capital, the next total the stock and everything else, the last their difference
        [$capital, $stock, $difference] = array_values(collect($rows)->filter(fn ($r) => $r['total'])->all());
        $this->assertEqualsWithDelta(-$this->ledgerMoney(true), $this->figure($capital['currency']), 0.01);
        $this->assertEqualsWithDelta($this->figure($stock['currency']) - $this->figure($capital['currency']), $this->figure($difference['currency']), 0.01);
        // per metal (the Gold column here): that metal's grams only
        $gold = BalanceSheet::metalKey(Metal::GOLD);
        $this->assertEqualsWithDelta($this->figure($stock[$gold]) - $this->figure($capital[$gold]), $this->figure($difference[$gold]), 0.01);
    }

    public function test_the_classic_balance_sheet_prints_capital_positive_too(): void
    {
        $response = $this->get('/balancesheet1')->assertOk()->assertSee('Capital (Partners & Equities)', false)->assertSee('>Difference<', false);

        $rows = collect($response->viewData('partyrows'))->keyBy(fn (array $r) => (int) $r['party']->id);
        $this->assertEqualsWithDelta(1000, $rows[$this->partner]['currencybalance'], 0.001);
        $this->assertEqualsWithDelta(50, $rows[$this->partner]['metals'][Metal::GOLD], 0.001);
        $this->assertEqualsWithDelta(-200, $rows[$this->secondPartner]['currencybalance'], 0.001);
        $this->assertEqualsWithDelta(-$this->ledgerMoney(true), $response->viewData('pecurrencybalance'), 0.01);
    }

    public function test_the_older_balance_sheets_print_capital_positive_too(): void
    {
        $response = $this->get('/balancesheet')->assertOk()->assertSee('Capital (Partners & Equities)', false);
        $rows = collect($response->viewData('partyrows'))->keyBy(fn (array $r) => (int) $r['party']->id);
        $this->assertEqualsWithDelta(1000, $rows[$this->partner]['currencybalance'], 0.001);
        $this->assertEqualsWithDelta(-200, $rows[$this->secondPartner]['currencybalance'], 0.001);

        $this->get('/admin/reports/balance-sheet-legacy')->assertOk()->assertSee('Capital (Partners &amp; Equities)', false);
    }

    public function test_the_accounts_list_prints_it_as_capital_too(): void
    {
        $this->assertEqualsWithDelta(800, AccountsTable::shown(Account::findOrFail($this->account)), 0.001);

        // every other account keeps its own sign
        $other = Account::query()->where('type', '<>', Account::SHAREHOLDERS)->firstOrFail();
        $this->assertEqualsWithDelta((float) fetchaccountbal($other->id)[1], AccountsTable::shown($other), 0.001);
    }

    public function test_capital_does_not_move_the_chart_of_accounts_grand_total(): void
    {
        $grandTotal = function (): float {
            BalanceCache::flush();
            $row = collect((new ChartOfAccounts)->rows(null, null, false))->first(fn ($r) => str_contains((string) ($r['name'] ?? ''), 'GRAND TOTAL'));

            return $this->figure($row['balance']);
        };
        $before = $grandTotal();

        DB::table('tbl_party')->where('id', $this->partner)->update(['currency_opening_balance' => 5000]);
        $this->assertEqualsWithDelta($before, $grandTotal(), 0.001);

        $this->get('/chartofaccounts')->assertSee('GRAND TOTAL (without capital)');
    }

    public function test_capital_does_not_move_the_account_balances_total(): void
    {
        $total = function (): float {
            BalanceCache::flush();
            $row = collect(AccountBalances::rows(null, null, true))->last();

            return $this->figure($row['balance']);
        };
        $before = $total();

        DB::table('tbl_party')->where('id', $this->partner)->update(['currency_opening_balance' => 5000]);
        $this->assertEqualsWithDelta($before, $total(), 0.001);

        BalanceCache::flush();
        $this->assertEqualsWithDelta($before, $this->get('/accountbalances')->assertOk()->assertSee('Total without capital')->viewData('totalbalance'), 0.001);
    }

    public function test_assets_and_liabilities_does_not_add_it_to_the_assets(): void
    {
        $ids = fn () => array_column((new AssetsAndLiabilities)->build(null, null)['assetrows'], 1);

        $this->assertNotContains($this->account, array_map('intval', $ids()));

        // the partners are the page's Capital table, untouched by the account
        $with = (new AssetsAndLiabilities)->build(null, null)['totalassets'];
        DB::table('tbl_account')->where('type', Account::SHAREHOLDERS)->delete();
        BalanceCache::flush();

        $this->assertSame($with, (new AssetsAndLiabilities)->build(null, null)['totalassets']);

        $this->get('/assetsandliabilities')->assertOk();
    }

    // ------------------------------------------------------------------ branches

    public function test_a_new_branch_on_the_classic_form_gets_one(): void
    {
        $this->post('/modals/modaladdbranch', ['saveaddbranch' => '1', 'metaltypesaddbranch' => [Metal::GOLD], 'nameaddbranch' => 'Brand New Branch'])->assertRedirect();

        $id = (int) DB::table('tbl_branch')->where('name', 'Brand New Branch')->value('id');

        $this->assertGreaterThan(0, $id);
        $this->assertTrue(DB::table('tbl_account')->where('branch', $id)->where('type', Account::SHAREHOLDERS)->exists());
    }

    public function test_it_does_not_keep_a_branch_in_use_and_goes_with_it(): void
    {
        $empty = $this->row('tbl_branch', ['name' => 'Empty Account Branch']);
        Party::ensureShareholders();

        $this->assertFalse(validatedeletebranch($empty));

        Branch::query()->findOrFail($empty)->delete();

        $this->assertFalse(DB::table('tbl_account')->where('branch', $empty)->exists());
        $this->assertFalse(DB::table('tbl_party')->where('branch', $empty)->exists());
    }

    /** FTA plan F20: records are never purged automatically — a branch above the licence limit is kept. */
    public function test_a_branch_over_the_licence_limit_is_kept_with_it(): void
    {
        DB::table('tbl_party')->where('id', $this->secondPartner)->delete();
        DB::table('tbl_party')->where('id', $this->partner)->update(['currency_opening_balance' => 0, 'metal_opening_balance' => 0]);

        config(['legacy.branch_limit' => DB::table('tbl_branch')->count() - 1]);

        (new Housekeeping)->terminate(Request::create('/')->setUserResolver(fn () => $this->admin), new Response);

        $this->assertTrue(DB::table('tbl_branch')->where('id', $this->branch)->exists());
        $this->assertTrue(DB::table('tbl_account')->where('id', $this->account)->exists());
    }
}
