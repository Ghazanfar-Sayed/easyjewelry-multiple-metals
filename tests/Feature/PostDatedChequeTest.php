<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Models\User;
use App\Services\ChequeAuditService;
use App\Services\PostDatedTransactions;
use App\Services\SiteConfig;
use App\Services\TransactionCurrencyAuditService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\ChequePayment;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\PostDatedCheque;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Post dated cheques issued (App\Support\PostDatedCheque): the expense / the party on the voucher's date, the bank on
 * the cheque date by itself, the "Post Dated Cheques Issued" liability in between — for Enter Cheque and a cheque
 * paid out with a currency transaction, never for a cheque received.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PostDatedChequeTest.php
 */
class PostDatedChequeTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $supplier;

    private int $bank;

    private int $expense;

    private string $today;

    private string $due;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]);
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->today = date('Y-m-d');
        $this->due = date('Y-m-d', strtotime('+7 days'));

        $this->branch = $this->row('tbl_branch', ['name' => 'PDC Test Branch']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'PDC Supplier', 'type' => 2, 'contact_number' => 'PDC-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->bank = $this->account('PDC Bank', 1);
        $this->expense = $this->account('PDC Rent', 2);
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

    // ------------------------------------------------------------------ Enter Cheque

    public function test_a_post_dated_cheque_takes_the_bank_down_on_its_cheque_date(): void
    {
        $id = $this->postClassic(['chequedate' => date('d/m/Y', strtotime($this->due))]);

        $this->assertSame($this->due, DB::table('tbl_expense_main')->where('id', $id)->value('chequedate'));
        $this->assertSame([$this->due], DB::table('tbl_expense')->where('expense_id', $id)->pluck('chequedate')->all());

        $before = date('Y-m-d', strtotime('+6 days'));
        foreach ([$this->today => 0.0, $before => 0.0, $this->due => -1000.0] as $day => $bank) {
            $this->assertEqualsWithDelta($bank, $this->balance($this->bank, $day), 0.001, 'the bank on '.$day);
            $this->assertEqualsWithDelta(1000, $this->balance($this->expense, $day), 0.001, 'the expense counts from the voucher date');
            $this->assertEqualsWithDelta(1000 + $bank, PostDatedCheque::balance(null, $day, $this->branch), 0.001, 'owed on '.$day);
            $lines = $this->trialBalance($day);
            $this->assertEqualsWithDelta($bank === 0.0 ? -1000 : 0, $lines['pdc_issued'], 0.001);
            $this->assertEqualsWithDelta($bank, $lines['account:'.$this->bank] ?? 0, 0.001);
        }

        // a period with only the cheque date in it: the liability goes down, the bank goes down
        $lines = $this->ledger($this->due, $this->due);
        $this->assertSame([['2400', 1000.0, 0.0], ['ACC-'.$this->bank, 0.0, 1000.0]], $lines['POSTDATEDCHEQUE-'.$id]);
    }

    public function test_every_term_but_pdc_is_paid_by_the_bank_at_once(): void
    {
        // only a PDC has a cheque date, whatever is posted
        foreach ([ChequePayment::BUY_AND_PAY, ChequePayment::BANK_WIRE, ChequePayment::CARD] as $mode) {
            $id = $this->postClassic(['payment_mode' => $mode, 'chequedate' => date('d/m/Y', strtotime($this->due))]);
            $this->assertNull(DB::table('tbl_expense_main')->where('id', $id)->value('chequedate'));
        }
        $this->assertEqualsWithDelta(-3000, $this->balance($this->bank, $this->today), 0.001);
        $this->assertEqualsWithDelta(0, $this->trialBalance($this->today)['pdc_issued'] ?? 0, 0.001);
    }

    public function test_a_pdc_needs_a_cheque_date_after_the_voucher_in_both_uis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $count = fn (): array => [DB::table('tbl_expense_main')->count(), DB::table('tbl_transaction_currency')->count()];
        $before = $count();

        foreach (['', $this->today, date('Y-m-d', strtotime('-1 day'))] as $day) {
            $typed = $day === '' ? '' : date('d/m/Y', strtotime($day));
            $this->from('/enterexpense')->post('/enterexpense?branch='.$this->branch, $this->fields(['chequedate' => $typed]))
                ->assertSessionHas('swal', fn (array $swal) => str_contains($swal['text'], 'A PDC needs a cheque date'));
            $this->panelForm($day)->call('create')->assertHasFormErrors(['chequedate']);

            $this->from('/entertransactionc')->post('/entertransactionc?branch='.$this->branch, $this->paymentFields(['chequedate' => $typed]))
                ->assertSessionHas('swal', fn (array $swal) => str_contains($swal['text'], 'A PDC needs a cheque date'));
            Livewire::test(ListTransactionCurrencies::class)
                ->callAction('create', ['chequedate' => $day ?: null] + $this->panelPayment(), ['branch' => $this->branch])->assertHasActionErrors(['chequedate']);
        }

        $this->assertSame($before, $count(), 'nothing was saved');
    }

    public function test_a_pdc_payment_is_saved_in_both_uis_and_named_pdc(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->post('/entertransactionc?branch='.$this->branch, $this->paymentFields(['chequedate' => date('d/m/Y', strtotime($this->due))]))->assertRedirect();
        Livewire::test(ListTransactionCurrencies::class)->callAction('create', ['chequedate' => $this->due] + $this->panelPayment(), ['branch' => $this->branch])->assertHasNoActionErrors();

        $rows = DB::table('tbl_transaction_currency')->where('bank_account', $this->bank)->get();
        $this->assertSame([[6, $this->due], [6, $this->due]], $rows->map(fn ($r) => [(int) $r->method, substr((string) $r->chequedate, 0, 10)])->all());
        $this->assertEqualsWithDelta(0, $this->balance($this->bank, $this->today), 0.001);
        $this->assertEqualsWithDelta(-100, $this->balance($this->bank, $this->due), 0.001);

        $id = $rows[0]->id;
        $this->get('/viewtransactionsc')->assertOk()->assertSee('PDC');
        $this->get('/voucherc?id='.$id)->assertOk()->assertSee('PDC');
        $this->get('/dailyreport?branch='.$this->branch)->assertOk()->assertSee('PDC');
        $this->assertSame('PDC', TransactionCurrencyAuditService::captureState($id)['method'] ?? null);
    }

    public function test_the_migration_turns_cheques_post_dated_by_their_date_into_pdc(): void
    {
        $id = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);
        $plain = $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);
        DB::table('tbl_expense_main')->where('id', $id)->update(['chequedate' => $this->due]);
        DB::table('tbl_expense')->where('expense_id', $id)->update(['chequedate' => $this->due]);
        $received = $this->payment(['type' => 2, 'method' => 4, 'amount' => 5]);
        $cheque = $this->payment(['type' => 1, 'method' => 4, 'amount' => 5, 'chequedate' => '1970-01-01']);

        (require database_path('migrations/2026_12_23_170000_mark_post_dated_cheques_as_pdc.php'))->up();

        $this->assertSame([7, 1], [(int) DB::table('tbl_expense_main')->where('id', $id)->value('payment_mode'), (int) DB::table('tbl_expense_main')->where('id', $plain)->value('payment_mode')]);
        $this->assertSame(7, (int) DB::table('tbl_expense')->where('expense_id', $id)->value('payment_mode'));
        $this->assertSame([6, 4], [(int) DB::table('tbl_transaction_currency')->where('id', $received)->value('method'), (int) DB::table('tbl_transaction_currency')->where('id', $cheque)->value('method')]);
    }

    public function test_the_panel_saves_shows_and_edits_the_cheque_date(): void
    {
        $this->panelForm($this->due)->call('create')->assertHasNoFormErrors();
        $id = (int) DB::table('tbl_expense_main')->max('id');

        $this->assertEqualsWithDelta(0, $this->balance($this->bank, $this->today), 0.001);
        $this->assertEqualsWithDelta(-1000, $this->balance($this->bank, $this->due), 0.001);

        Livewire::test(ViewExpense::class, ['record' => $id])->assertOk()->assertSee('Post dated: the bank goes down on this date');
        Livewire::test(EditExpense::class, ['record' => $id])->assertOk()->assertFormSet(fn (array $state) => $this->assertStringStartsWith($this->due, (string) $state['chequedate']));
        $this->assertSame($this->due, ChequeAuditService::captureState($id)['cheque_date']);

        // Classic edit: made an ordinary cheque, the bank has paid today
        $this->get('/editexpense?id='.$id)->assertOk()->assertSee('value="'.date('d/m/Y', strtotime($this->due)).'"', false);
        $this->get('/viewexpense?id='.$id)->assertOk()->assertSee('value="'.date('d/m/Y', strtotime($this->due)).'"', false);
        $this->get('/viewexpenses')->assertOk()->assertSee('Post dated</span>', false);
        $this->get('/chequeprint?id='.$id)->assertOk()->assertSee('Cheque date');
        $this->post('/editexpense?id='.$id, $this->fields(['saveeditexpense' => 1, 'exchangerateeditexpense' => 1, 'payment_mode' => ChequePayment::BUY_AND_PAY]))->assertRedirect('/viewexpenses');
        $this->assertEqualsWithDelta(-1000, $this->balance($this->bank, $this->today), 0.001);
    }

    // ------------------------------------------------------------------ currency transactions

    public function test_a_post_dated_cheque_paid_to_a_party_waits_and_one_received_does_not(): void
    {
        $paid = $this->payment(['type' => 1, 'amount' => 400]);
        $this->payment(['type' => 2, 'amount' => 90]);
        // a date left on a payment that is not a cheque means nothing
        $this->payment(['type' => 1, 'method' => 1, 'amount' => 6]);
        // nor does a later date on an ordinary cheque
        $this->payment(['type' => 1, 'method' => 4, 'amount' => 4]);

        BalanceCache::flush();
        $this->assertEqualsWithDelta(400 - 90 + 10, (float) fetchpartbal($this->supplier, $this->today)[2], 0.001, 'the party is settled on the payment date');
        $this->assertEqualsWithDelta(80, $this->balance($this->bank, $this->today), 0.001);
        $this->assertEqualsWithDelta(-320, $this->balance($this->bank, $this->due), 0.001);

        $this->assertEqualsWithDelta(-400, $this->trialBalance($this->today)['pdc_issued'], 0.001);
        $this->assertEqualsWithDelta(0, $this->trialBalance($this->due)['pdc_issued'], 0.001);
        $this->assertSame([['2400', 400.0, 0.0], ['ACC-'.$this->bank, 0.0, 400.0]], $this->ledger($this->due, $this->due)['POSTDATEDPAYMENT-'.$paid]);

        $this->get('/entertransactionc?branch='.$this->branch)->assertOk()->assertSee('>PDC</option>', false);
        $this->get('/edittransactionc?id='.$paid)->assertOk()->assertSee('>PDC</option>', false);
    }

    public function test_foreign_currency_cheques_balance_on_every_day(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'PDX', 'exchange_rate' => 3.7]);
        $bank = $this->account('PDC USD Bank', 1, $usd);
        $expense = $this->account('PDC USD Rent', 2, $usd);
        $party = $this->row('tbl_party', ['party_name' => 'PDC USD Party', 'type' => 2, 'contact_number' => 'PDX-'.uniqid(), 'currency' => $usd, 'branch' => $this->branch]);

        $this->postClassic(['chequedate' => date('d/m/Y', strtotime($this->due)), 'currency' => $usd, 'expense_account' => $bank, 'bank_account' => [$expense], 'party' => $party, 'exchangerateenterexpense' => 3.6]);
        $this->payment(['type' => 1, 'amount' => 100, 'currency' => $usd, 'bank_account' => $bank, 'party' => $party, 'exchangerate' => 3.5]);

        $now = $this->trialBalance($this->today);
        $this->assertEqualsWithDelta(-(3600 + 370), $now['pdc_issued'], 0.001);
        $this->assertEqualsWithDelta(3970, PostDatedCheque::balance(null, $this->today, $this->branch), 0.001, 'the reports show the Trial Balance figure');
        $this->assertEqualsWithDelta(0, $now['account:'.$bank] ?? 0, 0.001);

        $then = $this->trialBalance($this->due);
        $this->assertEqualsWithDelta(0, $then['pdc_issued'], 0.001);
        $this->assertEqualsWithDelta(-1100 * 3.7, $then['account:'.$bank], 0.001, "the bank at today's rate");
    }

    // ------------------------------------------------------------------ lists and reports

    public function test_the_bank_statement_shows_the_cheque_on_its_cheque_date_in_both_uis(): void
    {
        $this->postClassic(['chequedate' => date('d/m/Y', strtotime($this->due))]);
        $this->payment(['type' => 1, 'amount' => 400]);

        $rows = fn (string $to): array => array_values(array_filter(
            (new \ReflectionMethod(AccountStatement::class, 'ledgerRows'))->invoke(null, $this->bank, ['1970-01-01', $to]),
            fn (array $r) => $r['currency_debit'] > 0,
        ));
        $this->assertSame([], $rows($this->today));
        $this->assertSame([$this->due, $this->due], array_column($rows($this->due), 'date'));
        $this->assertStringContainsString('post dated, issued '.date('d/m/Y'), $rows($this->due)[0]['type']);

        $this->get('/accountstatement?id='.$this->bank)->assertOk()->assertDontSee('PDC Test cheque');
        $this->get('/accountstatement?id='.$this->bank.'&todate='.date('d-m-Y', strtotime($this->due)))->assertOk()
            ->assertSee('PDC Test cheque')->assertSee('post dated, issued '.date('d/m/Y'));
    }

    public function test_the_sheets_show_the_liability_until_it_is_paid(): void
    {
        $sheet = fn (string $day) => collect((new BalanceSheet)->build(null, $day));
        $figure = fn (string $day): float => (float) str_replace(',', '', strip_tags((string) ($sheet($day)->first(fn ($r) => str_contains($r['type'], 'Post Dated Cheques Issued'))['currency'] ?? '0')));
        $chart = fn (string $day): float => (float) str_replace(',', '', strip_tags((string) (collect((new ChartOfAccounts)->rows(null, $day, false))->first(fn ($r) => str_contains($r['type'], 'Post Dated Cheques Issued'))['balance'] ?? '0')));
        $difference = fn (string $day): float => (float) str_replace(',', '', strip_tags((string) $sheet($day)->last()['currency']));

        // whatever cheques the development database already has are taken off
        $was = [$figure($this->today), $chart($this->today), $difference($this->today), $figure($this->due), $difference($this->due)];
        $this->payment(['type' => 1, 'amount' => 400]);
        BalanceCache::flush();

        $this->assertEqualsWithDelta(-400, $figure($this->today) - $was[0], 0.01);
        $this->assertEqualsWithDelta(-400, $chart($this->today) - $was[1], 0.01);
        $this->assertEqualsWithDelta(0, $difference($this->today) - $was[2], 0.01, 'the sheet is as balanced as before the cheque');
        BalanceCache::flush();
        $this->assertEqualsWithDelta(0, $figure($this->due) - $was[3], 0.01);
        $this->assertEqualsWithDelta(0, $difference($this->due) - $was[4], 0.01);

        foreach (['balancesheet1', 'chartofaccounts', 'assetsandliabilities', 'companybalancesheet', 'profitandlosssheet'] as $page) {
            BalanceCache::flush();
            $this->get('/'.$page)->assertOk()->assertSee('Post Dated Cheques Issued');
        }
        foreach (['reports/balance-sheet', 'chart-of-accounts', 'reports/assets-and-liabilities', 'reports/company-balance-sheet', 'reports/profit-and-loss-sheet'] as $page) {
            BalanceCache::flush();
            $this->get('/admin/'.$page)->assertOk()->assertSee('Post Dated Cheques Issued');
        }
    }

    public function test_the_post_dated_tab_lists_the_cheque_by_its_cheque_date(): void
    {
        $id = $this->postClassic(['chequedate' => date('d/m/Y', strtotime($this->due)), 'chequenumber' => '000777']);
        $this->postClassic(['payment_mode' => ChequePayment::BUY_AND_PAY]);

        $listed = function (array $input): array {
            $service = app(PostDatedTransactions::class);

            return $service->present($service->search(PostDatedTransactions::criteria($input))['rows']);
        };
        $rows = $listed(['party' => $this->supplier]);

        $this->assertSame(['cheque-'.$id], array_keys($rows));
        $this->assertSame('PDC Bank', $rows['cheque-'.$id]['bank']);
        $row = $rows['cheque-'.$id];
        $this->assertSame(['In 7 days', date('d/M/Y'), '000777'], [$row['due'], $row['entry_date'], $row['cheque']]);

        // the bank of a currency transaction, both banks of a transfer, none on a cheque paid from a party
        $paid = $this->payment(['type' => 1, 'amount' => 400]);
        $transfer = $this->row('tbl_bank_transfer', ['date' => $this->due, 'from_bank_account' => $this->bank, 'to_bank_account' => $this->account('PDC Cash', 1), 'amount' => 5, 'to_amount' => 5, 'branch' => $this->branch]);
        $credit = $this->postClassic(['payment_mode' => ChequePayment::BANK_WIRE, 'expense_account' => 'P-'.$this->supplier, 'date' => date('d/m/Y', strtotime($this->due))]);
        $rows = $listed([]);
        $this->assertSame(['PDC Bank', 'PDC Bank → PDC Cash', ''], [$rows['currency_txn-'.$paid]['bank'], $rows['bank_transfer-'.$transfer]['bank'], $rows['cheque-'.$credit]['bank']]);

        $this->get('/postdatedtransactions')->assertOk()->assertSee('<th>Bank</th>', false)->assertSee('PDC Bank → PDC Cash');
        $this->get('/admin/post-dated-transactions')->assertOk()->assertSee('PDC Bank → PDC Cash');
    }

    // ------------------------------------------------------------------ helpers

    private function account(string $name, int $type, int $currency = 1): int
    {
        return $this->row('tbl_account', ['name' => $name, 'type' => $type, 'parentcategory' => $type, 'currency' => $currency, 'branch' => $this->branch]);
    }

    private function payment(array $values): int
    {
        return $this->row('tbl_transaction_currency', $values + ['method' => PostDatedCheque::METHOD_PDC, 'date' => $this->today, 'chequedate' => $this->due, 'party' => $this->supplier,
            'currency' => 1, 'exchangerate' => 1, 'bank_account' => $this->bank, 'memo' => 'PDC payment', 'branch' => $this->branch, 'creator' => (int) $this->admin->userid]);
    }

    /** The Classic Enter Currency Transaction form: a PDC of 50 paid to the supplier. */
    private function paymentFields(array $extra): array
    {
        return $extra + ['saveentertransaction' => 1, 'entertransactioncbranch' => $this->branch, 'type' => 1, 'method' => PostDatedCheque::METHOD_PDC, 'date' => date('d/m/Y'),
            'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1, 'bank_account' => $this->bank, 'amount' => 50, 'chequenumber' => '000321'];
    }

    /** The same in the panel's form. */
    private function panelPayment(): array
    {
        return ['branch' => $this->branch, 'type' => 1, 'method' => PostDatedCheque::METHOD_PDC, 'date' => $this->today, 'party' => $this->supplier,
            'currency' => 1, 'exchangerate' => 1, 'bank_account' => $this->bank, 'amount' => 50, 'chequenumber' => '000321'];
    }

    private function postClassic(array $extra): int
    {
        $this->post('/enterexpense?branch='.$this->branch, $this->fields($extra))->assertRedirect('/viewexpenses');

        return (int) DB::table('tbl_expense_main')->max('id');
    }

    private function fields(array $extra): array
    {
        return $extra + ['saveenterexpense' => 1, 'enterexpensebranch' => $this->branch, 'exchangerateenterexpense' => 1, 'payment_mode' => ChequePayment::PDC,
            'date' => date('d/m/Y'), 'taxtype' => 2, 'expense_account' => $this->bank, 'party' => $this->supplier, 'currency' => 1, 'memo' => 'PDC Test cheque',
            'subtotal' => 1000, 'vat' => 0, 'total' => 1000, 'bank_account' => [$this->expense], 'memoi' => ['PDC Test cheque'], 'amount' => [1000]];
    }

    private function panelForm(string $chequedate)
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::test(CreateExpense::class)
            ->fillForm(['branch' => $this->branch, 'taxtype' => 2, 'date' => $this->today, 'currency' => 1, 'payment_mode' => ChequePayment::PDC])
            ->fillForm(['expense_account' => $this->bank, 'party' => $this->supplier, 'chequedate' => $chequedate,
                'lines' => [['bank_account' => $this->expense, 'memo' => '', 'subtotal' => 1000, 'vat_recoverable' => true]]]);
    }

    private function balance(int $account, string $day): float
    {
        BalanceCache::flush();

        return (float) fetchaccountbal($account, null, $day)[1];
    }

    /** @return array<string, float> line key => debit − credit of the branch, checked to be balanced */
    private function trialBalance(string $day): array
    {
        $tb = app(TrialBalanceService::class)->build(null, $day, $this->branch, true, true);
        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.001, 'balanced on '.$day);

        return array_column(array_map(fn (array $r) => ['key' => $r['key'], 'amount' => (float) $r['debit'] - (float) $r['credit']], $tb['rows']), 'amount', 'key');
    }

    /** @return array<string, list<array{0: string, 1: float, 2: float}>> transaction id => [account id, debit, credit] */
    private function ledger(string $from, string $to): array
    {
        $ledger = app(TrialBalanceService::class)->ledger($from, $to, $this->branch);
        $this->assertTrue($ledger['balanced']);
        $out = [];
        foreach ($ledger['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                $out[$line['transaction_id']][] = [(string) $account['id'], round($line['debit'], 4), round($line['credit'], 4)];
            }
        }

        return array_map(function (array $lines) {
            usort($lines, fn ($a, $b) => $b[1] <=> $a[1]);

            return $lines;
        }, $out);
    }
}
