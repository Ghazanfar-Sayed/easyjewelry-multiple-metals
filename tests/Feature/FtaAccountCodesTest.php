<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountCodes as AccountCodesPage;
use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Filament\Resources\Accounts\Pages\EditAccount;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Support\TransactionMath;
use App\Models\Account;
use App\Models\Role;
use App\Models\User;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\AccountCodes;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.4: QuickBooks account numbers (App\Support\AccountCodes). tbl_account.code is optional
 * and unique, typed on both account forms, shown as "1015 · Name" on the lists, pickers, Chart of
 * Accounts, account statement, Trial Balance and General Ledger of both UIs; the General Ledger and
 * the FTA Audit File use it as the account ID (ACC-<id> without one), and the system / party control
 * accounts have fixed numbers an administrator may change. On a branch and dates of their own (April 2033):
 *   10/04  invoice to a Retail customer, Fix, 1000 + 50 VAT
 *   11/04  VAT paid to the FTA from the numbered bank, 30
 *   12/04  journal: 100 from the numbered bank to the bank without a number
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaAccountCodesTest.php
 */
class FtaAccountCodesTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2033-04-01';

    private const TO = '2033-04-30';

    private User $admin;

    private int $branch;

    private int $bank;

    private int $plain;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'account_codes' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        Account::flushTree();
        config(['legacy.branch_limit' => 100]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->branch = $this->row('tbl_branch', ['name' => 'Codes Branch']);
        $customer = $this->row('tbl_party', ['party_name' => 'Codes Customer', 'type' => 1, 'contact_number' => '0511', 'currency' => 1, 'branch' => $this->branch, 'trn' => '100111222300003', 'country' => 'AE']);
        $this->bank = $this->row('tbl_account', ['name' => 'Codes Bank', 'code' => '1015', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->plain = $this->row('tbl_account', ['name' => 'Codes Plain Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);

        $this->invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2033-04-10', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $this->invoice, 'description' => 'Ring 22K', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => $this->branch]);
        $this->row('tbl_transaction_currency', ['type' => 1, 'party' => 0, 'amount' => 30, 'currency' => 1, 'method' => 1, 'bank_account' => $this->bank, 'date' => '2033-04-11', 'branch' => $this->branch]);
        $this->row('tbl_journal', ['date' => '2033-04-12', 'from_account' => $this->bank, 'from_party' => 0, 'to_account' => $this->plain, 'to_party' => 0, 'amount' => 100, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->branch]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        Account::flushTree();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the rules

    public function test_a_code_is_optional_unique_and_never_a_system_number(): void
    {
        $this->assertNull(AccountCodes::error(null));
        $this->assertNull(AccountCodes::error('  '));
        $this->assertNull(AccountCodes::error('1016'));
        $this->assertNull(AccountCodes::error('1015', $this->bank), 'an account keeps its own number');
        $this->assertStringContainsString('already used by Codes Bank', (string) AccountCodes::error('1015'));
        $this->assertStringContainsString('VAT Payable', (string) AccountCodes::error('2200'));
        $this->assertStringContainsString('Parties — ', (string) AccountCodes::error('1201'));
        $this->assertStringContainsString('ACC-', (string) AccountCodes::error('ACC-5'));
        $this->assertNotNull(AccountCodes::error('10 15'));
        $this->assertNotNull(AccountCodes::error(str_repeat('1', 21)));

        // MySQL: the unique key holds any number of accounts without a number
        $this->row('tbl_account', ['name' => 'Codes No Number', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->assertGreaterThan(1, DB::table('tbl_account')->whereNull('code')->count());
    }

    public function test_the_system_numbers_have_defaults_an_administrator_can_change(): void
    {
        $this->assertSame('2200', AccountCodes::system('vat'));
        $this->assertSame('1201', AccountCodes::party(1));
        $this->assertSame('3100', AccountCodes::system('shareholders'));

        $this->assertSame([], AccountCodes::saveSystem(['vat' => '2210']));
        $this->assertSame('2210', AccountCodes::system('vat'));
        $this->assertSame('{"vat":"2210"}', DB::table('tbl_config')->where('id', 1)->value('account_codes'));

        $this->assertNotSame([], AccountCodes::saveSystem(['vat' => '1015']), 'the number of an account');
        $this->assertNotSame([], AccountCodes::saveSystem(['vat' => '4000']), 'the number of Sales — Metal');
        $this->assertSame('2210', AccountCodes::system('vat'), 'nothing saved');

        $this->assertSame([], AccountCodes::saveSystem(['vat' => '']));
        $this->assertSame('2200', AccountCodes::system('vat'), 'empty: back to the default');
        $this->assertNull(DB::table('tbl_config')->where('id', 1)->value('account_codes'));
    }

    public function test_number_accounts_suggests_by_type_and_writes_only_what_was_confirmed(): void
    {
        $rent = $this->row('tbl_account', ['name' => 'Codes Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $before = DB::table('tbl_account')->whereNotNull('code')->count();

        $suggested = collect(AccountCodes::suggest($this->branch))->keyBy('id');
        $this->assertSame($before, DB::table('tbl_account')->whereNotNull('code')->count(), 'a suggestion writes nothing');
        $this->assertFalse($suggested->has($this->bank), 'a numbered account is not renumbered');
        $plainCode = (int) $suggested[$this->plain]['code'];
        $rentCode = (int) $suggested[$rent]['code'];
        $this->assertTrue($plainCode >= 1010 && $plainCode <= 1099 && $plainCode !== 1015, 'a bank: 10xx');
        $this->assertTrue($rentCode >= 6010 && $rentCode <= 6899, 'an expense: 6xxx');

        // only the ticked one; an account numbered meanwhile is skipped
        DB::table('tbl_account')->where('id', $rent)->update(['code' => '6999']);
        $result = AccountCodes::apply([$this->plain => (string) $plainCode, $rent => (string) $rentCode]);
        $this->assertSame(1, $result['saved']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame((string) $plainCode, AccountCodes::of($this->plain));
        $this->assertSame('6999', AccountCodes::of($rent));
    }

    // ------------------------------------------------------------------ the forms

    public function test_the_classic_forms_save_check_and_clear_the_number(): void
    {
        $add = fn (string $name, string $code) => $this->post('/modals/modaladdaccount', [
            'nameaddaccount' => $name, 'codeaddaccount' => $code, 'typeaddaccount' => '6', 'descriptionaddaccount' => '',
            'currencyaddaccount' => 1, 'branchaddaccount' => $this->branch,
        ])->assertRedirect();

        $add('Codes Deposit', ' 1110 ');
        $deposit = (int) DB::table('tbl_account')->where('name', 'Codes Deposit')->value('id');
        $this->assertSame('1110', AccountCodes::of($deposit));

        $add('Codes Twin', '1110');
        $this->assertFalse(DB::table('tbl_account')->where('name', 'Codes Twin')->exists(), 'a number in use is refused');
        $add('Codes Vat', '2200');
        $this->assertFalse(DB::table('tbl_account')->where('name', 'Codes Vat')->exists(), 'a system number is refused');
        $add('Codes None', '');
        $this->assertNull(AccountCodes::of((int) DB::table('tbl_account')->where('name', 'Codes None')->value('id')));

        $edit = fn (array $extra) => $this->post('/modals/modaleditaccount', array_merge([
            'editaccountid' => $deposit, 'nameeditaccount' => 'Codes Deposit', 'descriptioneditaccount' => '',
            'typeeditaccount' => '6', 'currencyeditaccount' => 1, 'brancheditaccount' => $this->branch,
        ], $extra))->assertRedirect();
        $edit(['codeeditaccount' => '1015']);
        $this->assertSame('1110', AccountCodes::of($deposit), 'another account\'s number is refused');
        $edit([]);
        $this->assertSame('1110', AccountCodes::of($deposit), 'a form without the field keeps it');
        $edit(['codeeditaccount' => '1120']);
        $this->assertSame('1120', AccountCodes::of($deposit));
        $edit(['codeeditaccount' => '']);
        $this->assertNull(AccountCodes::of($deposit));

        $this->get('/ajax/ajaxedit?type=13&id='.$this->bank)->assertOk()->assertJsonPath('code', '1015');
        $this->get('/viewaccounts')->assertOk()->assertSee('Account No.')->assertSee('1015');
    }

    public function test_the_filament_form_saves_and_checks_the_number(): void
    {
        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 6, 'name' => 'Codes Panel Deposit', 'code' => '1130', 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasNoFormErrors();
        $id = (int) DB::table('tbl_account')->where('name', 'Codes Panel Deposit')->value('id');
        $this->assertSame('1130', AccountCodes::of($id));

        Livewire::test(CreateAccount::class)
            ->fillForm(['type' => 6, 'name' => 'Codes Panel Twin', 'code' => '1015', 'currency' => 1, 'branch' => $this->branch])
            ->call('create')
            ->assertHasFormErrors(['code']);
        $this->assertFalse(DB::table('tbl_account')->where('name', 'Codes Panel Twin')->exists());

        Livewire::test(EditAccount::class, ['record' => $id])
            ->assertFormSet(['code' => '1130'])
            ->fillForm(['code' => '4000'])
            ->call('save')
            ->assertHasFormErrors(['code']);
        Livewire::test(EditAccount::class, ['record' => $id])
            ->fillForm(['code' => ''])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull(AccountCodes::of($id));

        Livewire::test(ListAccounts::class)->assertSee('Account No.')->assertSee('1015');
    }

    public function test_the_account_numbers_page_of_both_uis(): void
    {
        $this->get('/accountcodes')->assertOk()->assertSee('VAT Payable')->assertSee('2200')->assertSee('Suggest numbers');
        $this->get('/accountcodes?suggest=1')->assertOk()->assertSee('Codes Plain Bank')->assertSee('Number the ticked accounts');

        $this->post('/accountcodes', ['action' => 'system', 'system' => ['vat' => '2205']])->assertRedirect('/accountcodes');
        $this->assertSame('2205', AccountCodes::system('vat'));
        $this->post('/accountcodes', ['action' => 'number', 'code' => [$this->plain => '1017'], 'tick' => [$this->plain]])->assertRedirect('/accountcodes');
        $this->assertSame('1017', AccountCodes::of($this->plain));

        Livewire::test(AccountCodesPage::class)
            ->assertSee('VAT Payable')
            ->assertSet('system.vat', '2205')
            ->assertSet('system.party-1', '1201')
            ->set('system.vat', '2200')
            ->call('saveSystem')
            ->call('suggest');
        $this->assertSame('2200', AccountCodes::system('vat'));

        $rent = $this->row('tbl_account', ['name' => 'Codes Panel Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        Livewire::test(AccountCodesPage::class)
            ->call('suggest')
            ->assertSee('Codes Panel Rent')
            ->set('chosen.'.$rent, '6500')
            ->call('apply');
        $this->assertSame('6500', AccountCodes::of($rent));
    }

    public function test_numbering_needs_the_right_to_edit_accounts_in_both_uis(): void
    {
        $role = Role::create(['name' => 'Codes viewer', 'allowedurls' => 'viewaccounts.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'account.view']);
        $viewer = User::create([
            'username' => 'codes.viewer', 'useremail' => 'codes.viewer@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
        LegacyAccess::flush();
        $this->actingAs($viewer);
        $this->assertFalse(AccountCodes::canNumber());

        // a viewer sees the numbers, read only: no suggestions, no number box, no Save
        $this->get('/accountcodes')->assertOk()->assertSee('VAT Payable')->assertSee('Read only')
            ->assertDontSee('accountcodes?suggest=1')->assertDontSee('name="system[vat]"', false);
        $this->get('/accountcodes?suggest=1')->assertOk()->assertDontSee('name="tick[]"', false)->assertDontSee('Number the ticked accounts');
        // … and the server refuses a post made by hand
        $this->post('/accountcodes', ['action' => 'number', 'code' => [$this->plain => '1017'], 'tick' => [$this->plain]])->assertForbidden();
        $this->post('/accountcodes', ['action' => 'system', 'system' => ['vat' => '2205']])->assertForbidden();
        $this->assertNull(AccountCodes::of($this->plain));
        $this->assertSame('2200', AccountCodes::system('vat'));

        Livewire::test(AccountCodesPage::class)->assertOk()->assertSee('Read only')->assertDontSeeHtml('wire:click="suggest"')
            ->call('suggest')->assertForbidden();
        Livewire::test(AccountCodesPage::class)->set('chosen', [$this->plain => '1017'])->set('ticked', [$this->plain => true])
            ->call('apply')->assertForbidden();
        Livewire::test(AccountCodesPage::class)->set('system.vat', '2205')->call('saveSystem')->assertForbidden();
        $this->assertNull(AccountCodes::of($this->plain));

        // with the right to edit accounts the user numbers accounts; the system numbers stay the administrator's
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => AccountCodes::NUMBER_PERMISSION]);
        LegacyAccess::flush();
        $this->assertTrue(AccountCodes::canNumber());
        $this->get('/accountcodes')->assertOk()->assertSee('accountcodes?suggest=1')->assertDontSee('Read only');
        $this->post('/accountcodes', ['action' => 'number', 'code' => [$this->plain => '1017'], 'tick' => [$this->plain]])->assertRedirect('/accountcodes');
        $this->assertSame('1017', AccountCodes::of($this->plain));
        $this->post('/accountcodes', ['action' => 'system', 'system' => ['vat' => '2205']])->assertForbidden();

        $rent = $this->row('tbl_account', ['name' => 'Codes Viewer Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        Livewire::test(AccountCodesPage::class)->call('suggest')->assertSee('Codes Viewer Rent')->set('chosen.'.$rent, '6501')->call('apply');
        $this->assertSame('6501', AccountCodes::of($rent));
        Livewire::test(AccountCodesPage::class)->set('system.vat', '2205')->call('saveSystem')->assertForbidden();
        $this->assertSame('2200', AccountCodes::system('vat'));
    }

    // ------------------------------------------------------------------ the reports

    public function test_the_general_ledger_uses_the_numbers_and_equals_the_trial_balance(): void
    {
        $service = app(TrialBalanceService::class);
        $ledger = $service->ledger(self::FROM, self::TO, $this->branch);
        $ids = array_column($ledger['accounts'], 'id');

        $this->assertTrue($ledger['balanced']);
        $this->assertContains('1015', $ids, 'a numbered account');
        $this->assertContains('ACC-'.$this->plain, $ids, 'an account without a number keeps its old ID');
        $this->assertContains('1201', $ids, 'the Retail control account');
        $this->assertContains('2200', $ids, 'VAT Payable');
        $this->assertContains('4000', $ids, 'Sales — Metal');
        foreach ($ids as $id) {
            $this->assertDoesNotMatchRegularExpression('/^(SYS|PTY)-/', $id);
        }

        // every closing balance is its Trial Balance line
        $trial = $service->build(self::FROM, self::TO, $this->branch);
        $tb = [];
        foreach ($trial['rows'] as $row) {
            $id = $row['code'] ?? (str_starts_with($row['key'], 'account:') ? 'ACC-'.substr($row['key'], 8) : $row['key']);
            $tb[$id] = round((float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0), 2);
        }
        foreach ($ledger['accounts'] as $account) {
            $this->assertSame($tb[$account['id']] ?? 0.0, round($account['closing'], 2), $account['id'].' '.$account['name']);
        }
        $this->assertSame(round($trial['debit'], 2), round($trial['credit'], 2));

        // a changed system number follows everywhere
        AccountCodes::saveSystem(['vat' => '2210']);
        $this->assertContains('2210', array_column(app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->branch)['accounts'], 'id'));
        $this->assertSame('2210', collect(app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->branch)['rows'])->firstWhere('label', 'VAT Payable')['code']);
    }

    public function test_the_fta_audit_file_uses_the_numbers_and_passes_its_self_check(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'company_name' => 'Codes Jewellers', 'company_name_ar' => 'مجوهرات',
            'tax_agency_name' => 'Tax Partners', 'tan' => '20012345', 'tax_agent_name' => 'A. Agent', 'taan' => '30012345']);
        app(SiteConfig::class)->refresh();

        $service = app(FafExportService::class);
        $data = $service->build(self::FROM, self::TO);
        $this->assertSame([], $service->check($data));

        $accounts = array_unique(array_column($data['ledger'], 'AccountID'));
        $this->assertContains('1015', $accounts);
        $this->assertContains('ACC-'.$this->plain, $accounts);
        $this->assertContains('2200', $accounts);
        $this->assertSame(round($data['ledger_debit'], 2), round($data['ledger_credit'], 2));
        $this->assertStringContainsString(',1015,Codes Bank,', $service->csv($data));
    }

    public function test_both_uis_show_the_numbers(): void
    {
        $period = 'fromdate=2033-04-01&todate=2033-04-30&branch='.$this->branch;

        // Trial Balance, General Ledger
        $this->get('/trialbalance?dates=custom&fromdate=01/04/2033&todate=30/04/2033&branch='.$this->branch)->assertOk()
            ->assertSee('1015 · Codes Bank')->assertSee('2200 · VAT Payable')->assertSee('1201 · Parties — ');
        $this->get('/generalledger?'.$period)->assertOk()->assertSee('1015 · Codes Bank')->assertSee('ACC-'.$this->plain.' · Codes Plain Bank');
        Livewire::test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => '2033-04-01', 'todate' => '2033-04-30', 'branch' => $this->branch]])
            ->assertSee('1015 · Codes Bank')->assertSee('2200 · VAT Payable');
        Livewire::test(GeneralLedger::class)->set('fromdate', self::FROM)->set('todate', self::TO)->set('branch', $this->branch)
            ->assertSee('1015 · Codes Bank');

        // Chart of Accounts
        $this->get('/chartofaccounts?todate=2033-04-30')->assertOk()->assertSee('<b>1015</b> &middot; ', false)->assertSee('<b>2200</b> &middot; VAT Payable', false);
        $names = array_map(fn ($r) => trim(html_entity_decode(strip_tags((string) $r['name']))), (new ChartOfAccounts)->rows(null, '30/04/2033', false, 1));
        $this->assertContains('1015 · Codes Bank (AED)', $names);
        // VAT Payable under its own name in both UIs, as on the Trial Balance (it said "VAT Balance")
        $all = array_map(fn ($r) => trim(html_entity_decode(strip_tags((string) $r['name']))), (new ChartOfAccounts)->rows(null, '30/04/2033', false));
        $this->assertContains('2200 · VAT Payable', $all);
        $this->assertNotContains('2200 · VAT Balance (AED)', $all);

        // account statement
        $this->get('/accountstatement?id='.$this->bank)->assertOk()->assertSee('1015 · Codes Bank');
        $this->assertSame('1015 · Codes Bank', AccountStatement::build($this->bank, null, null)['accountname']);

        // pickers
        $this->assertStringContainsString('Bank > 1015 · Codes Bank (', fetchselectaccount($this->branch, 1));
        $this->assertStringContainsString('Bank > 1015 · Codes Bank (', TransactionMath::accountOptions($this->branch)[$this->bank]);
        $this->assertStringContainsString('Bank > Codes Plain Bank (', TransactionMath::accountOptions($this->branch)[$this->plain]);
    }
}
