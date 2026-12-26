<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Models\Account;
use App\Models\User;
use App\Services\ChequeAuditService;
use App\Services\PartyBalanceService;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Services\VatRegisterService;
use App\Support\BalanceCache;
use App\Support\ChequeNumberCheck;
use App\Support\ChequePayment;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Enter Cheque (App\Support\ChequePayment): the Payment terms only say how it was paid; what is posted follows from the
 * two sides, each an account or a party. Paid from an account: the account pays and a party is only a name on the
 * cheque. Paid from a party: no bank moves and the party is credited (accounts payable) in its balance, its statement
 * and the Trial Balance / General Ledger, until a currency payment settles it. A line charges an expense account, or
 * moves the money to a bank, to cash or to a party, without VAT.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ChequePaymentModeTest.php
 */
class ChequePaymentModeTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $supplier;

    private int $bank;

    private int $expense;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->today = date('Y-m-d');

        $this->branch = $this->row('tbl_branch', ['name' => 'CPM Test Branch']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'CPM Supplier', 'type' => 2, 'contact_number' => 'CPM-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->bank = $this->row('tbl_account', ['name' => 'CPM Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->expense = $this->row('tbl_account', ['name' => 'CPM Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        LegacyAccess::flush();
        ClosingDate::instance()->refresh();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ classic

    public function test_the_classic_form_lists_accounts_and_parties_on_both_sides_and_asks_for_no_party(): void
    {
        $cash = $this->row('tbl_account', ['name' => "CPM Owner's Cash", 'type' => Account::CASH, 'parentcategory' => Account::CASH, 'currency' => 1, 'branch' => $this->branch]);

        $page = $this->get('/enterexpense?branch='.$this->branch)->assertOk()
            ->assertSeeInOrder(['Paid from', '<option value="'.$this->bank.'" >', '<option value="P-'.$this->supplier.'">Party > CPM Supplier'], false)
            ->assertDontSee('name="party"', false);

        // the options of a new line are a JavaScript string: the apostrophe of a name must not end it
        $this->assertSame(1, preg_match("/var lineOptions = '(.*?)';/", (string) $page->getContent(), $match));
        $options = json_decode('"'.$match[1].'"');
        foreach ([$this->expense, $this->bank, $cash, 'P-'.$this->supplier] as $value) {
            $this->assertMatchesRegularExpression('/<option value="'.$value.'" ?>/', $options);
        }
    }

    public function test_a_classic_buy_and_pay_cheque_is_paid_from_the_bank(): void
    {
        $this->get('/enterexpense?branch='.$this->branch)->assertOk()
            ->assertSee('name="payment_mode"', false)->assertSeeInOrder(['Payment terms', '>Bank</option>', '>Cheque</option>', '>Credit Card</option>', '>PDC</option>', '>Cash</option>'], false)
            ->assertDontSee('<option value="2" >Credit</option>', false)->assertDontSee('<option value="6" >Zelle</option>', false);

        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);

        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::BUY_AND_PAY, $this->bank, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertSame([ChequePayment::BUY_AND_PAY], DB::table('tbl_expense')->where('expense_id', $id)->pluck('payment_mode')->map(fn ($m) => (int) $m)->all());

        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001, 'the bank paid it');
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001, 'the party is only a name on a paid cheque');
        $this->assertTrialBalanceBalanced();
        $this->assertSame([['Cash Disbursement', 'ACC-'.$this->bank, '', 1000.0]], $this->ledgerCreditsOf($id));

        $this->get('/viewexpenses')->assertOk()->assertSee('Paid from')->assertSee('CPM Bank');
    }

    public function test_a_classic_cheque_paid_from_a_party_credits_it_and_moves_no_bank(): void
    {
        $vat = 1000 * (float) cfg('vat_rate') / 100;

        // a name posted with it is not kept: it is paid from the chosen party
        $id = $this->postClassic(['payment_mode' => ChequePayment::BANK_WIRE, 'expense_account' => 'P-'.$this->supplier, 'party' => $this->other(), 'taxtype' => 1, 'vat' => $vat, 'total' => 1000 + $vat]);

        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::BANK_WIRE, 0, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertSame(0, DB::table('tbl_expense')->where('expense_id', $id)->where('expense_account', '<>', 0)->count(), 'no line names a bank');

        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001, 'no bank moved');
        $this->assertEqualsWithDelta(-(1000 + $vat), $this->supplierBalance(), 0.001, 'owed to the party with its VAT');
        $this->assertEqualsWithDelta(1000 + $vat, (float) fetchaccountbal($this->expense)[1], 0.001, 'the expense is charged as on a paid cheque');
        $this->assertTrialBalanceBalanced();
        $this->assertSame([['AP', '1202', 'CPM Supplier', round(1000 + $vat, 6)]], $this->ledgerCreditsOf($id), 'the General Ledger credits the party (AP), not a bank');

        // the statements and lists show it as a credit of the party, never a bank payment
        $this->get('/partystatement?id='.$this->supplier)->assertOk()->assertSee('Cheque (From)');
        $this->get('/accountstatement?id='.$this->bank)->assertOk()->assertDontSee('CPM Test cheque');
        $this->get('/viewexpenses')->assertOk()->assertSee('<span class="badge badge-info">Bank</span>', false)->assertSee('Party > CPM Supplier');
        $this->get('/dailyreport?branch='.$this->branch)->assertOk()->assertSee('Party > CPM Supplier');
        foreach (['/viewexpense', '/editexpense'] as $page) {
            $this->get($page.'?id='.$id)->assertOk()->assertSee("setValue(\"P-{$this->supplier}\" ,1)", false)->assertDontSee('name="party"', false);
        }

        // paying the party later (a currency payment from the bank) settles it
        $this->row('tbl_transaction_currency', ['type' => 1, 'method' => 1, 'date' => $this->today, 'party' => $this->supplier, 'currency' => 1,
            'bank_account' => $this->bank, 'amount' => 1000 + $vat, 'memo' => 'CPM settle', 'branch' => $this->branch]);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(-(1000 + $vat), $this->bankBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
    }

    public function test_the_classic_save_refuses_a_cheque_paid_from_nothing_or_from_what_it_charges(): void
    {
        $count = DB::table('tbl_expense_main')->count();

        $party = 'P-'.$this->supplier;
        foreach ([
            [['expense_account' => ''], 'Select the account or party it is paid from'],
            [['payment_mode' => ChequePayment::CREDIT_PARTY], 'Payment terms Credit is owed to a party'],
            [['bank_account' => [$this->bank]], 'CPM Bank is both what the cheque is paid from'],
            [['expense_account' => $party, 'bank_account' => [$party]], 'is both what the cheque is paid from'],
        ] as [$fields, $error]) {
            $this->postClassic($fields, returnResponse: true)->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], $error));
        }

        $this->assertSame($count, DB::table('tbl_expense_main')->count(), 'nothing was saved');
    }

    public function test_a_cheque_without_a_mode_stays_buy_and_pay(): void
    {
        // an older page / client that does not post the field
        $id = $this->postClassic([]);

        $this->assertSame(ChequePayment::BUY_AND_PAY, (int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'));
        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001);
    }

    public function test_editing_a_classic_cheque_switches_it_to_a_party_and_logs_it(): void
    {
        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);
        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001);

        $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'payment_mode' => ChequePayment::CASH, 'expense_account' => 'P-'.$this->supplier, 'exchangerateeditexpense' => 1]))
            ->assertRedirect('/viewexpenses');

        $this->assertSame(0, (int) DB::table('tbl_expense_main')->where('id', $id)->value('expense_account'));
        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001, 'the bank gets its money back');
        $this->assertEqualsWithDelta(-1000, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();

        $edit = DB::table('tbl_cheque_audit')->where('cheque_id', $id)->where('action', 'Edited')->latest('id')->first();
        $this->assertNotNull($edit);
        $snapshot = json_decode($edit->snapshot_json, true);
        $this->assertSame('Cash', $snapshot['payment']);
        $this->assertContains('Party > CPM Supplier', array_map(fn ($value) => is_string($value) ? trim(preg_replace('/ CPM-\w+$/', '', $value)) : $value, $snapshot));
        $this->assertSame([], array_diff(['Payment terms', 'Paid from'], array_column(ChequeAuditService::headerFields(), 'label')));
    }

    // ------------------------------------------------------------------ panel

    public function test_a_panel_cheque_paid_from_a_party_credits_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->assertFormFieldExists('payment_mode')
            ->set('data.branch', $this->branch)
            ->set('data.taxtype', 2)
            ->assertSee('Paid from')->assertDontSee('Party on this cheque')
            ->call('create')
            ->assertHasErrors(['data.expense_account']);

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.taxtype', 2)
            ->set('data.payment_mode', ChequePayment::CASH)
            ->set('data.expense_account', 'P-'.$this->supplier)
            ->assertSee('The party is credited with the total')
            ->set('data.memo', 'CPM panel cheque')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
            ->call('create')
            ->assertHasNoErrors();

        $id = (int) DB::table('tbl_expense_main')->where('memo', 'CPM panel cheque')->value('id');
        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::CASH, 0, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001);
        $this->assertEqualsWithDelta(-400, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();

        Livewire::test(ViewExpense::class, ['record' => $id])->assertOk()->assertSee('Paid from')->assertSee('CPM Supplier')->assertSee('The party is credited with the total');

        // the bank instead of the party on the edit page: it pays, and no name is left behind
        Livewire::test(EditExpense::class, ['record' => $id])
            ->assertFormSet(['payment_mode' => ChequePayment::CASH, 'expense_account' => 'P-'.$this->supplier, 'party' => null])
            ->set('data.expense_account', null)
            ->call('save')
            ->assertHasErrors(['data.expense_account'])
            ->set('data.expense_account', $this->bank)
            ->call('save')
            ->assertHasNoErrors();

        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([$this->bank, 0], [(int) $main->expense_account, (int) $main->party]);
        $this->assertEqualsWithDelta(-400, $this->bankBalance(), 0.001);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
    }

    public function test_every_other_payment_term_is_kept_and_paid_from_the_bank_in_both_uis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $terms = [ChequePayment::BANK_WIRE => 'Bank', ChequePayment::CARD => 'Credit Card', ChequePayment::CASH => 'Cash'];

        $paid = 0;
        foreach ($terms as $mode => $label) {
            $id = $this->postClassic(['payment_mode' => $mode]);
            $paid += 1000;

            $main = DB::table('tbl_expense_main')->where('id', $id)->first();
            $this->assertSame([$mode, $this->bank], [(int) $main->payment_mode, (int) $main->expense_account]);
            $this->assertSame([$mode], DB::table('tbl_expense')->where('expense_id', $id)->pluck('payment_mode')->map(fn ($m) => (int) $m)->all());
            $this->assertSame([['Cash Disbursement', 'ACC-'.$this->bank, '', 1000.0]], $this->ledgerCreditsOf($id));
            $this->get('/viewexpenses')->assertOk()->assertSee('<span class="badge badge-success">'.$label.'</span>', false);
            $this->get('/chequeprint?id='.$id)->assertOk()->assertSeeInOrder(['Payment terms', $label]);

            // both edit pages open with the term it was saved with, and saving keeps it
            Livewire::test(EditExpense::class, ['record' => $id])->assertFormSet(['payment_mode' => $mode]);
            $this->get('/editexpense?id='.$id)->assertOk()->assertSee('<option value="'.$mode.'" selected>', false);
            $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'payment_mode' => $mode, 'exchangerateeditexpense' => 1]))->assertRedirect('/viewexpenses');
            $this->assertSame($mode, (int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'));

            Livewire::test(CreateExpense::class, ['branch' => $this->branch])
                ->set('data.branch', $this->branch)->set('data.taxtype', 2)->set('data.payment_mode', $mode)
                ->assertFormFieldVisible('expense_account')
                ->set('data.expense_account', $this->bank)->set('data.memo', 'CPM panel '.$label)
                ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
                ->call('create')->assertHasNoErrors();
            $paid += 400;
            $this->assertSame($mode, (int) DB::table('tbl_expense_main')->where('memo', 'CPM panel '.$label)->value('payment_mode'));
        }

        $this->assertEqualsWithDelta(-$paid, $this->bankBalance(), 0.001);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
    }

    public function test_a_document_saved_with_a_term_no_longer_offered_keeps_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach ([ChequePayment::CREDIT_PARTY => ['Credit', 'P-'.$this->supplier, 'info'], ChequePayment::ZELLE => ['Zelle', $this->bank, 'success']] as $mode => [$label, $from, $badge]) {
            $id = $this->postClassic(['expense_account' => $from]);
            foreach (['tbl_expense_main' => 'id', 'tbl_expense' => 'expense_id'] as $table => $key) {
                DB::table($table)->where($key, $id)->update(['payment_mode' => $mode]);
            }

            $this->get('/viewexpenses')->assertOk()->assertSee('<span class="badge badge-'.$badge.'">'.$label.'</span>', false);
            $this->get('/editexpense?id='.$id)->assertOk()->assertSee('<option value="'.$mode.'" selected>'.$label.'</option>', false);
            Livewire::test(EditExpense::class, ['record' => $id])->assertFormSet(['payment_mode' => $mode])->call('save')->assertHasNoErrors();
            $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'payment_mode' => $mode, 'expense_account' => $from, 'exchangerateeditexpense' => 1]))->assertRedirect('/viewexpenses');
            $this->assertSame($mode, (int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'));

            Livewire::test(CreateExpense::class, ['branch' => $this->branch])
                ->set('data.branch', $this->branch)->set('data.payment_mode', $mode)
                ->call('create')->assertHasErrors(['data.payment_mode']);
        }
    }

    public function test_lines_on_a_party_a_bank_and_an_expense_post_each_side_and_only_the_expense_has_vat(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $rate = (float) cfg('vat_rate') / 100;
        $cash = $this->row('tbl_account', ['name' => 'CPM Petty Cash', 'type' => Account::CASH, 'parentcategory' => Account::CASH, 'currency' => 1, 'branch' => $this->branch]);
        $lines = [[$this->expense, 0, 100, 100 * $rate], [0, $this->supplier, 300, 0], [$cash, 0, 50, 0]];
        $total = 450 + 100 * $rate;

        $classic = $this->postClassic(['taxtype' => 1, 'party' => '', 'subtotal' => 450, 'vat' => 100 * $rate, 'total' => $total,
            'bank_account' => [$this->expense, 'P-'.$this->supplier, $cash], 'memoi' => ['rent', 'on account', 'to the till'], 'amount' => [100, 300, 50],
            'vat_recoverable' => [1, 0, 0]]);

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.taxtype', 1)->set('data.payment_mode', ChequePayment::BANK_WIRE)
            ->set('data.expense_account', $this->bank)->set('data.memo', 'CPM panel sides')
            ->set('data.lines', [
                'l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 100, 'vat_recoverable' => true],
                'l2' => ['bank_account' => 'P-'.$this->supplier, 'memo' => 'on account', 'subtotal' => 300, 'vat_recoverable' => false],
                'l3' => ['bank_account' => $cash, 'memo' => 'to the till', 'subtotal' => 50, 'vat_recoverable' => true],
            ])
            ->call('create')->assertHasNoErrors();
        $panel = (int) DB::table('tbl_expense_main')->where('memo', 'CPM panel sides')->value('id');

        foreach ([$classic, $panel] as $id) {
            $main = DB::table('tbl_expense_main')->where('id', $id)->first();
            $this->assertEqualsWithDelta($total, (float) $main->total, 0.001);
            $this->assertEqualsWithDelta(100 * $rate, (float) $main->vat, 0.001);
            $stored = DB::table('tbl_expense')->where('expense_id', $id)->orderBy('id')->get()
                ->map(fn ($line) => [(int) $line->bank_account, (int) $line->line_party, (float) $line->subtotal, (float) $line->vat, (int) $line->vat_recoverable])->all();
            $this->assertEquals(array_map(fn (array $line) => [...$line, 1], $lines), $stored);
            $this->get('/viewexpenses')->assertOk()->assertSee('CPM Supplier');
            $this->get('/viewexpense?id='.$id)->assertOk()->assertSee("setValue(\"P-{$this->supplier}\" ,1)", false);
            Livewire::test(ViewExpense::class, ['record' => $id])->assertOk()->assertSee('CPM Supplier')->assertSee('CPM Petty Cash');
        }

        // twice the document: the party is paid, the till filled, the bank down
        $this->assertEqualsWithDelta(600, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(100, (float) fetchaccountbal($cash)[1], 0.001);
        $this->assertEqualsWithDelta(-2 * $total, $this->bankBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
        $this->get('/partystatement?id='.$this->supplier)->assertOk()->assertSee('Cheque (To)');
        $this->assertStringStartsWith($this->today, PartyBalanceService::lastChanges([$this->supplier])[$this->supplier]['at']);

        // the VAT on Expense register counts the rent only
        $register = collect(app(VatRegisterService::class)->expenses($this->today, $this->today, $this->branch)['rows'] ?? []);
        $this->assertCount(2, $register);
        $this->assertEqualsWithDelta(200, $register->sum('net'), 0.001);

        // an edit keeps what each line charges, and the party cannot be deleted
        Livewire::test(EditExpense::class, ['record' => $classic])->call('save')->assertHasNoErrors();
        $this->assertSame([0, $this->supplier, 0], DB::table('tbl_expense')->where('expense_id', $classic)->orderBy('id')->pluck('line_party')->map(fn ($id) => (int) $id)->all());
        $this->assertTrue(partyhasrecords($this->supplier));
    }

    public function test_the_party_named_on_an_old_cheque_is_kept_in_both_uis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $id = $this->postClassic([]);
        $named = fn (): array => array_map('intval', (array) DB::table('tbl_expense_main')->where('id', $id)->first(['expense_account', 'party']));

        $this->get('/editexpense?id='.$id)->assertOk()->assertSee('name="party" id="party" value="'.$this->supplier.'"', false);
        Livewire::test(EditExpense::class, ['record' => $id])->assertSee('Party on this cheque')->assertSee('CPM Supplier')
            ->assertFormSet(['expense_account' => (string) $this->bank, 'party' => $this->supplier])
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['expense_account' => $this->bank, 'party' => $this->supplier], $named());
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
    }

    public function test_the_panel_refuses_the_same_side_twice_and_what_is_not_in_its_list(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $elsewhere = $this->row('tbl_party', ['party_name' => 'CPM Elsewhere', 'type' => 2, 'contact_number' => 'CPM-'.uniqid(), 'currency' => 1, 'branch' => $this->branch + 1]);
        $page = fn (mixed $from, mixed $to) => Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.payment_mode', ChequePayment::CASH)->set('data.expense_account', $from)->set('data.memo', 'CPM refused')
            ->set('data.lines', ['l1' => ['bank_account' => $to, 'memo' => '', 'subtotal' => 10]])
            ->call('create');

        $page($this->bank, $this->bank)->assertNotified('CPM Bank is both what the cheque is paid from and what a line charges. Choose another one for the line.');
        $page('P-'.$elsewhere, $this->expense)->assertHasErrors(['data.expense_account']);
        $page($this->expense, $this->expense)->assertHasErrors(['data.expense_account']);
        $page($this->bank, 'P-'.$elsewhere)->assertHasErrors(['data.lines.l1.bank_account']);
        $this->assertSame(0, DB::table('tbl_expense_main')->where('memo', 'CPM refused')->count());

        // the parties are in the open list, and found by name
        $form = Livewire::test(CreateExpense::class, ['branch' => $this->branch])->set('data.branch', $this->branch)->instance()->form;
        $select = $form->getFlatFields()['expense_account'];
        $this->assertSame([(string) $this->bank, 'P-'.$this->supplier], array_map('strval', array_keys($select->getOptions())));
        $this->assertSame(['P-'.$this->supplier], array_keys($select->getSearchResults('supplier')));
    }

    public function test_the_cheque_number_is_kept_for_a_cheque_only_and_shown_in_both_uis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $number = fn (int $id): string => (string) DB::table('tbl_expense_main')->where('id', $id)->value('chequenumber');

        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY, 'chequenumber' => ' 000123 ']);
        $this->assertSame('000123', $number($id), 'its leading zeros too');
        $this->get('/viewexpenses')->assertOk()->assertSee('<td>000123</td>', false);
        foreach (['/viewexpense', '/editexpense'] as $page) {
            $this->get($page.'?id='.$id)->assertOk()->assertSee('id="chequenumber" value="000123"', false);
        }
        $this->get('/chequeprint?id='.$id)->assertOk()->assertSeeInOrder(['Cheque number', '000123']);
        Livewire::test(ViewExpense::class, ['record' => $id])->assertSee('000123');
        Livewire::test(EditExpense::class, ['record' => $id])->assertFormSet(['chequenumber' => '000123']);

        // a new number is logged; another payment term has none
        $edit = fn (array $fields) => $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'exchangerateeditexpense' => 1] + $fields))->assertRedirect('/viewexpenses');
        $edit(['payment_mode' => ChequePayment::BUY_AND_PAY, 'chequenumber' => '000124']);
        $audit = DB::table('tbl_cheque_audit')->where('cheque_id', $id)->where('action', 'Edited')->latest('id')->first();
        $this->assertSame('000124', json_decode($audit->snapshot_json, true)['cheque_number']);
        $edit(['payment_mode' => ChequePayment::BANK_WIRE, 'chequenumber' => '000124']);
        $this->assertSame('', $number($id));

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.taxtype', 2)
            ->assertFormFieldVisible('chequenumber')
            ->set('data.payment_mode', ChequePayment::BANK_WIRE)->assertFormFieldHidden('chequenumber')
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->set('data.chequenumber', '000777')->set('data.expense_account', $this->bank)->set('data.memo', 'CPM panel number')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
            ->call('create')->assertHasNoErrors();
        $this->assertSame('000777', $number((int) DB::table('tbl_expense_main')->where('memo', 'CPM panel number')->value('id')));
    }

    public function test_a_used_cheque_number_stops_the_classic_save_until_the_user_uses_it_anyway(): void
    {
        $count = fn (): int => DB::table('tbl_expense_main')->where('expense_account', $this->bank)->count();
        $first = $this->postClassic(['chequenumber' => '000123']);
        $check = fn (string $number, int $id = 0, ?int $bank = null): ?string => $this->getJson('/ajax/ajaxchequenumberused?bank='.($bank ?? $this->bank).'&number='.$number.'&id='.$id)->assertOk()->json('warning');

        $this->assertStringContainsString('Cheque number 123 is already used on Voucher #'.$first.' (', $check('123'), 'leading zeros make no difference');
        $this->assertNull($check('000124'));
        $this->assertNull($check(''));
        $this->assertNull($check('000123', $first), 'a cheque is not its own duplicate');
        $other = $this->row('tbl_account', ['name' => 'CPM Bank 2', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->assertNull($check('000123', 0, $other), 'another bank has its own cheque book');

        // stopped, then used anyway; an answer given for another number does not count
        foreach ([[], [ChequeNumberCheck::FIELD => $this->bank.':999']] as $answer) {
            $this->postClassic(['chequenumber' => '000123'] + $answer, returnResponse: true)
                ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'already used on Voucher #'.$first));
        }
        $this->assertSame(1, $count(), 'nothing was saved');
        $second = $this->postClassic(['chequenumber' => '000123', ChequeNumberCheck::FIELD => $this->bank.':000123']);
        $this->assertSame(2, $count());

        // editing: not asked again while the number stays, asked when it becomes a used one
        $edit = fn (int $id, string $number) => $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'exchangerateeditexpense' => 1, 'chequenumber' => $number]));
        $edit($second, '000123')->assertRedirect('/viewexpenses')->assertSessionMissing('swal');
        $edit($second, '000125')->assertRedirect('/viewexpenses');
        $edit($second, '000123')->assertSessionHas('swal');
        $this->assertSame('000125', DB::table('tbl_expense_main')->where('id', $second)->value('chequenumber'));

        // a cheque paid out with a currency transaction is of the same cheque book; one received is not
        foreach ([1 => '000500', 2 => '000600'] as $type => $number) {
            $this->row('tbl_transaction_currency', ['type' => $type, 'method' => 4, 'date' => $this->today, 'party' => $this->supplier, 'currency' => 1,
                'bank_account' => $this->bank, 'amount' => 10, 'chequenumber' => $number, 'branch' => $this->branch]);
        }
        $this->assertStringContainsString('Currency Transaction #', (string) $check('000500'));
        $this->assertNull($check('000600'));
    }

    public function test_only_a_user_who_enters_cheques_of_the_branch_may_look_up_a_cheque_number(): void
    {
        $this->postClassic(['chequenumber' => '000123']);
        $url = '/ajax/ajaxchequenumberused?bank='.$this->bank.'&number=000123';
        $user = function (int $branch, array $permissions): User {
            $role = $this->row('tbl_role', ['name' => 'CPM role '.uniqid(), 'allowedurls' => 'enterexpense.php']);
            foreach ($permissions as $permission) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
            }
            $id = $this->row('tbl_user', ['username' => 'cpm'.uniqid(), 'useremail' => uniqid('cpm').'@example.test', 'password' => 'x', 'branch' => $branch, 'role' => $role, 'last_activity' => now()]);
            LegacyAccess::flush();

            return User::where('userid', $id)->firstOrFail();
        };

        $this->actingAs($user($this->branch, ['cheque.create']))->getJson($url)->assertOk()->assertJsonPath('key', $this->bank.':000123');
        $this->actingAs($user($this->branch, []))->getJson($url)->assertForbidden();
        $this->actingAs($user($this->branch + 1, ['cheque.create']))->getJson($url)->assertForbidden();
    }

    public function test_a_used_cheque_number_stops_the_panel_save_until_the_user_uses_it_anyway(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->postClassic(['chequenumber' => '000123']);
        $saved = fn (string $memo): int => DB::table('tbl_expense_main')->where('memo', $memo)->count();
        $page = fn (string $memo) => Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.taxtype', 2)
            ->set('data.chequenumber', '000123')->set('data.expense_account', $this->bank)->set('data.memo', $memo)
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]]);

        $close = $page('CPM panel close')->call('saveAndClose')->assertActionMounted('chequeNumberUsed');
        $this->assertStringContainsString('Cheque number 000123 is already used on Voucher #', (string) $close->instance()->getMountedAction()->getModalDescription());
        $this->assertSame(0, $saved('CPM panel close'), 'stopped');
        $close->callMountedAction()->assertHasNoErrors()->assertRedirect();
        $this->assertSame(1, $saved('CPM panel close'));

        // Save & New goes on as Save & New, and the next cheque is asked again
        $new = $page('CPM panel new')->call('createAnother')->assertActionMounted('chequeNumberUsed')->callMountedAction()->assertNoRedirect();
        $this->assertSame(1, $saved('CPM panel new'));
        $new->assertSet('chequeNumberAnyway', null)->assertSet('data.chequenumber', null);

        // going back saves nothing, and a free number is not asked about
        $page('CPM panel back')->call('saveAndClose')->unmountAction()->set('data.chequenumber', '000900')->call('saveAndClose')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('000900', DB::table('tbl_expense_main')->where('memo', 'CPM panel back')->value('chequenumber'));
    }

    public function test_a_used_cheque_number_in_a_closed_period_asks_for_both(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->postClassic(['chequenumber' => '000123']);
        ClosingDate::instance()->saveSettings('31/12', 'open-it');

        $page = Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.taxtype', 2)
            ->set('data.chequenumber', '000123')->set('data.expense_account', $this->bank)->set('data.memo', 'CPM panel closed')->set('data.date', '2025-06-01')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
            ->call('saveAndClose')->assertActionMounted('chequeNumberUsed')
            ->callMountedAction()->assertActionMounted('closingPassword');
        $this->assertSame(0, DB::table('tbl_expense_main')->where('memo', 'CPM panel closed')->count());

        $page->fillForm(['closing_password' => 'open-it'])->callMountedAction()->assertRedirect();
        $this->assertSame(1, DB::table('tbl_expense_main')->where('memo', 'CPM panel closed')->count());
    }

    // ------------------------------------------------------------------ helpers

    /** Post a cheque of one 1,000 Rent line (Tax-Free unless overridden); returns its id, or the response. */
    private function postClassic(array $extra, bool $returnResponse = false): mixed
    {
        $id = (int) DB::table('tbl_expense_main')->max('id') + 1;
        $response = $this->post('/enterexpense?branch='.$this->branch, $this->classicFields(['saveenterexpense' => 1, 'enterexpensebranch' => $this->branch, 'exchangerateenterexpense' => 1] + $extra));

        if ($returnResponse) {
            return $response;
        }

        $id = (int) DB::table('tbl_expense_main')->where('memo', 'CPM Test cheque')->max('id');
        $this->assertGreaterThan(0, $id, 'the cheque was saved');

        return $id;
    }

    private function classicFields(array $override): array
    {
        return $override + [
            'date' => date('d/m/Y'), 'taxtype' => 2, 'currency' => 1, 'expense_account' => $this->bank, 'party' => $this->supplier,
            'memo' => 'CPM Test cheque', 'subtotal' => 1000, 'vat' => 0, 'total' => 1000,
            'bank_account' => [$this->expense], 'memoi' => ['rent'], 'amount' => [1000],
        ];
    }

    /** Another party of the branch. */
    private function other(): int
    {
        return $this->row('tbl_party', ['party_name' => 'CPM Other', 'type' => 2, 'contact_number' => 'CPM-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
    }

    private function supplierBalance(): float
    {
        BalanceCache::flush();

        return (float) fetchpartbal($this->supplier)[2];
    }

    private function bankBalance(): float
    {
        BalanceCache::flush();

        return (float) fetchaccountbal($this->bank)[1];
    }

    private function assertTrialBalanceBalanced(): void
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build(null, $this->today, $this->branch, true);

        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.001, 'the Trial Balance of the branch is balanced');
    }

    /** The General Ledger lines of a cheque that credit something: [source type, ledger account id, line name, credit]. */
    private function ledgerCreditsOf(int $id): array
    {
        $out = [];
        foreach (app(TrialBalanceService::class)->ledger(null, $this->today, $this->branch)['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if ($line['transaction_id'] === 'CHEQUE-'.$id && $line['credit'] > 0) {
                    $out[] = [$line['source_type'], (string) $account['id'], (string) $line['name'], round((float) $line['credit'], 6)];
                }
            }
        }

        return $out;
    }
}
