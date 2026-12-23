<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Models\User;
use App\Services\ChequeAuditService;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\ChequePayment;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Enter Cheque "Buy and Pay" vs "Credit Party" (App\Support\ChequePayment — QuickBooks "Write
 * Checks" vs "Enter Bill"): a Buy and Pay cheque is paid from its bank and leaves the party alone;
 * a Credit Party cheque keeps no bank, moves no bank, and credits the party (accounts payable) in
 * its balance, its statement and the Trial Balance / General Ledger, until a currency payment
 * settles it. The expense account is charged the same way in both.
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
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ classic

    public function test_a_classic_buy_and_pay_cheque_is_paid_from_the_bank(): void
    {
        $this->get('/enterexpense?branch='.$this->branch)->assertOk()
            ->assertSee('name="payment_mode"', false)->assertSeeInOrder(['Payment terms', '>Cheque</option>', '>Cash</option>', '>Bank Wire</option>', '>Credit/Debit Card</option>', '>Zelle</option>', '>Credit</option>'], false);

        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);

        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::BUY_AND_PAY, $this->bank, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertSame([ChequePayment::BUY_AND_PAY], DB::table('tbl_expense')->where('expense_id', $id)->pluck('payment_mode')->map(fn ($m) => (int) $m)->all());

        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001, 'the bank paid it');
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001, 'the party is only a name on a paid cheque');
        $this->assertTrialBalanceBalanced();
        $this->assertSame([['Cash Disbursement', 'ACC-'.$this->bank, '', 1000.0]], $this->ledgerCreditsOf($id));

        $this->get('/viewexpenses')->assertOk()->assertSee('CPM Bank');
    }

    public function test_a_classic_credit_party_cheque_credits_the_party_and_moves_no_bank(): void
    {
        $vat = 1000 * (float) cfg('vat_rate') / 100;

        // the bank posted with it is not kept: a Credit Party cheque has none
        $id = $this->postClassic(['payment_mode' => ChequePayment::CREDIT_PARTY, 'taxtype' => 1, 'vat' => $vat, 'total' => 1000 + $vat]);

        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::CREDIT_PARTY, 0, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertSame(0, DB::table('tbl_expense')->where('expense_id', $id)->where('expense_account', '<>', 0)->count(), 'no line names a bank');

        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001, 'no bank moved');
        $this->assertEqualsWithDelta(-(1000 + $vat), $this->supplierBalance(), 0.001, 'owed to the party with its VAT');
        $this->assertEqualsWithDelta(1000 + $vat, (float) fetchaccountbal($this->expense)[1], 0.001, 'the expense is charged as on a paid cheque');
        $this->assertTrialBalanceBalanced();
        $this->assertSame([['AP', '1202', 'CPM Supplier', round(1000 + $vat, 6)]], $this->ledgerCreditsOf($id), 'the General Ledger credits the party (AP), not a bank');

        // the statements and lists show it as a credit of the party, never a bank payment
        $this->get('/partystatement?id='.$this->supplier)->assertOk()->assertSee('Cheque (Credit Party)');
        $this->get('/accountstatement?id='.$this->bank)->assertOk()->assertDontSee('CPM Test cheque');
        $this->get('/viewexpenses')->assertOk()->assertSee('<span class="badge badge-info">Credit</span>', false);
        $this->get('/dailyreport?branch='.$this->branch)->assertOk()->assertSee('Credit Party: CPM Supplier');
        $this->get('/viewexpense?id='.$id)->assertOk()->assertSee('cheque-bank', false);
        $this->get('/editexpense?id='.$id)->assertOk();

        // paying the party later (a currency payment from the bank) settles it
        $this->row('tbl_transaction_currency', ['type' => 1, 'method' => 1, 'date' => $this->today, 'party' => $this->supplier, 'currency' => 1,
            'bank_account' => $this->bank, 'amount' => 1000 + $vat, 'memo' => 'CPM settle', 'branch' => $this->branch]);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertEqualsWithDelta(-(1000 + $vat), $this->bankBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
    }

    public function test_the_classic_page_asks_for_the_bank_or_the_party(): void
    {
        $count = DB::table('tbl_expense_main')->count();

        $this->postClassic(['payment_mode' => ChequePayment::CREDIT_PARTY, 'party' => ''], returnResponse: true)
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Select the party to credit'));
        $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY, 'expense_account' => ''], returnResponse: true)
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Select the bank'));

        $this->assertSame($count, DB::table('tbl_expense_main')->count(), 'nothing was saved');
    }

    public function test_a_cheque_without_a_mode_stays_buy_and_pay(): void
    {
        // an older page / client that does not post the field
        $id = $this->postClassic([]);

        $this->assertSame(ChequePayment::BUY_AND_PAY, (int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'));
        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001);
    }

    public function test_editing_a_classic_cheque_switches_it_to_credit_party_and_logs_it(): void
    {
        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);
        $this->assertEqualsWithDelta(-1000, $this->bankBalance(), 0.001);

        $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'payment_mode' => ChequePayment::CREDIT_PARTY, 'exchangerateeditexpense' => 1]))
            ->assertRedirect('/viewexpenses');

        $this->assertSame(0, (int) DB::table('tbl_expense_main')->where('id', $id)->value('expense_account'));
        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001, 'the bank gets its money back');
        $this->assertEqualsWithDelta(-1000, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();

        $edit = DB::table('tbl_cheque_audit')->where('cheque_id', $id)->where('action', 'Edited')->latest('id')->first();
        $this->assertNotNull($edit);
        $this->assertSame('Credit', json_decode($edit->snapshot_json, true)['payment']);
        $this->assertContains('Payment terms', array_column(ChequeAuditService::headerFields(), 'label'));
    }

    // ------------------------------------------------------------------ panel

    public function test_a_panel_credit_party_cheque_credits_the_party(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->assertFormFieldExists('payment_mode')
            ->set('data.branch', $this->branch)
            ->set('data.taxtype', 2)
            ->set('data.payment_mode', ChequePayment::CREDIT_PARTY)
            ->assertFormFieldHidden('expense_account')
            ->call('create')
            ->assertHasErrors(['data.party']);

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.taxtype', 2)
            ->set('data.payment_mode', ChequePayment::CREDIT_PARTY)
            ->set('data.party', $this->supplier)
            ->set('data.memo', 'CPM panel cheque')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
            ->call('create')
            ->assertHasNoErrors();

        $id = (int) DB::table('tbl_expense_main')->where('memo', 'CPM panel cheque')->value('id');
        $main = DB::table('tbl_expense_main')->where('id', $id)->first();
        $this->assertSame([ChequePayment::CREDIT_PARTY, 0, $this->supplier], [(int) $main->payment_mode, (int) $main->expense_account, (int) $main->party]);
        $this->assertEqualsWithDelta(0, $this->bankBalance(), 0.001);
        $this->assertEqualsWithDelta(-400, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();

        Livewire::test(ViewExpense::class, ['record' => $id])->assertOk()->assertSee('Payment terms')->assertSee('Credit');

        // back to Buy and Pay on the edit page: the bank is asked for again and pays it
        Livewire::test(EditExpense::class, ['record' => $id])
            ->assertFormSet(['payment_mode' => ChequePayment::CREDIT_PARTY])
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->assertFormFieldVisible('expense_account')
            ->call('save')
            ->assertHasErrors(['data.expense_account'])
            ->set('data.expense_account', $this->bank)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([ChequePayment::BUY_AND_PAY, $this->bank], [(int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'), (int) DB::table('tbl_expense_main')->where('id', $id)->value('expense_account')]);
        $this->assertEqualsWithDelta(-400, $this->bankBalance(), 0.001);
        $this->assertEqualsWithDelta(0, $this->supplierBalance(), 0.001);
        $this->assertTrialBalanceBalanced();
    }

    public function test_every_other_payment_term_is_kept_and_paid_from_the_bank_in_both_uis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $terms = [ChequePayment::CASH => 'Cash', ChequePayment::BANK_WIRE => 'Bank Wire', ChequePayment::CARD => 'Credit/Debit Card', ChequePayment::ZELLE => 'Zelle'];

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
        $edit(['payment_mode' => ChequePayment::CASH, 'chequenumber' => '000124']);
        $this->assertSame('', $number($id));

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)->set('data.taxtype', 2)
            ->assertFormFieldVisible('chequenumber')
            ->set('data.payment_mode', ChequePayment::CASH)->assertFormFieldHidden('chequenumber')
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->set('data.chequenumber', '000777')->set('data.expense_account', $this->bank)->set('data.memo', 'CPM panel number')
            ->set('data.lines', ['l1' => ['bank_account' => $this->expense, 'memo' => 'rent', 'subtotal' => 400]])
            ->call('create')->assertHasNoErrors();
        $this->assertSame('000777', $number((int) DB::table('tbl_expense_main')->where('memo', 'CPM panel number')->value('id')));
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
