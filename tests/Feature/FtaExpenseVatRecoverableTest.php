<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\AccountCodes;
use App\Support\BalanceCache;
use App\Support\ChequePayment;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.2: the VAT of a cheque (expense) line can be marked "not recoverable" (entertainment,
 * VAT blocked under the UAE rules) in both UIs (App\Support\ExpenseVat). That VAT is a cost: it is left
 * out of VAT return Box 9, the VAT on Expense register and the VAT payable balance (VatLedger), and the
 * General Ledger posts it to the expense account, not to VAT. Audited.
 *
 * April 2032 on a branch of its own: rent 300 + 15 VAT (recoverable), client dinner 100 + 5 VAT (not).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaExpenseVatRecoverableTest.php
 */
class FtaExpenseVatRecoverableTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '15/04/2032';

    private const FROM = '2032-04-01';

    private const TO = '2032-04-30';

    private User $admin;

    private int $branch;

    private int $supplier;

    private int $bank;

    private int $rent;

    private int $dinner;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->branch = $this->row('tbl_branch', ['name' => 'EVR Test Branch', 'emirate' => 'DXB']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'EVR Supplier', 'type' => 2, 'contact_number' => 'EVR-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);
        $this->bank = $this->row('tbl_account', ['name' => 'EVR Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->rent = $this->row('tbl_account', ['name' => 'EVR Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->dinner = $this->row('tbl_account', ['name' => 'EVR Entertainment', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    private function classicFields(array $override): array
    {
        return $override + [
            'date' => self::DATE, 'taxtype' => 1, 'currency' => 1, 'payment_mode' => ChequePayment::BUY_AND_PAY, 'expense_account' => $this->bank,
            'party' => $this->supplier, 'memo' => 'EVR cheque', 'subtotal' => 400, 'vat' => 20, 'total' => 420,
            'bank_account' => [$this->rent, $this->dinner], 'memoi' => ['rent', 'client dinner'], 'amount' => [300, 100],
            'vat_recoverable' => ['1', '0'],
        ];
    }

    private function cheque(): int
    {
        return (int) DB::table('tbl_expense_main')->where('memo', 'EVR cheque')->max('id');
    }

    /** The General Ledger debits of the cheque: account id => debit. */
    private function ledgerDebits(int $id): array
    {
        $out = [];
        foreach (app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->branch)['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if ($line['transaction_id'] === 'CHEQUE-'.$id && $line['debit'] > 0) {
                    $out[(string) $account['id']] = round(($out[(string) $account['id']] ?? 0) + (float) $line['debit'], 2);
                }
            }
        }
        ksort($out);

        return $out;
    }

    private function assertOnlyTheRecoverableVatCounts(int $id): void
    {
        // VAT return Box 9: the rent line only
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $mine = array_values(array_filter($return['lines']['9'], fn ($l) => $l['kind'] === 'expense' && (int) $l['id'] === $id));
        $this->assertSame([[300.0, 15.0]], array_map(fn ($l) => [round($l['amount'], 2), round($l['vat'], 2)], $mine));

        // the VAT on Expense register and the VAT payable balance
        $register = app(VatRegisterService::class)->report('expenses', self::FROM, self::TO, $this->branch);
        $this->assertSame([[300.0, 15.0, 315.0]], array_map(fn ($r) => [round($r['net'], 2), round($r['vat'], 2), round($r['total'], 2)], $register['rows']));
        $lines = app(VatRegisterService::class)->lines('expenses', self::FROM, self::TO, $this->branch);
        $this->assertSame(['EVR Rent'], array_column($lines['rows'], 'account'));
        $this->assertSame(15.0, round(app(VatLedger::class)->summary(self::FROM, self::TO, $this->branch)['expenses']['vat'], 2));

        // the General Ledger: the dinner's VAT stays on the expense account
        // VAT Payable under its account number (FTA R1.4), sorted like ledgerDebits()
        $expected = ['ACC-'.$this->rent => 300.0, 'ACC-'.$this->dinner => 105.0, (string) AccountCodes::system('vat') => 15.0];
        ksort($expected);
        $this->assertSame($expected, $this->ledgerDebits($id));
        $trial = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->branch, true);
        $this->assertEqualsWithDelta($trial['debit'], $trial['credit'], 0.001);
    }

    public function test_a_classic_cheque_line_with_vat_not_recoverable(): void
    {
        $this->get('/enterexpense?branch='.$this->branch)->assertOk()->assertSee('name="vat_recoverable[]"', false)->assertSee('VAT recoverable');

        $this->post('/enterexpense?branch='.$this->branch, $this->classicFields(['saveenterexpense' => 1, 'enterexpensebranch' => $this->branch, 'exchangerateenterexpense' => 1]))
            ->assertRedirect('/viewexpenses');
        $id = $this->cheque();
        $this->assertGreaterThan(0, $id, 'the cheque was saved');

        $lines = DB::table('tbl_expense')->where('expense_id', $id)->orderBy('id')->get();
        $this->assertSame([[1, 15.0, 'SR'], [0, 5.0, 'SR']], $lines->map(fn ($l) => [(int) $l->vat_recoverable, (float) $l->vat, $l->vat_code])->all());
        $this->assertOnlyTheRecoverableVatCounts($id);

        $audit = DB::table('tbl_cheque_audit')->where('cheque_id', $id)->where('action', 'Added')->first();
        $this->assertSame(['Yes', 'No (a cost)'], array_column(json_decode($audit->snapshot_json, true)['lines'], 'vat_recoverable'));

        // the edit page shows the switch; making the dinner recoverable is logged before / after
        $this->get('/editexpense?id='.$id)->assertOk()->assertSee("$('.vatrecoverable'+editcount).val(\"0\")", false);
        $this->post('/editexpense?id='.$id, $this->classicFields(['saveeditexpense' => 1, 'exchangerateeditexpense' => 1, 'vat_recoverable' => ['1', '1']]))
            ->assertRedirect('/viewexpenses');
        $this->assertSame([1, 1], DB::table('tbl_expense')->where('expense_id', $id)->orderBy('id')->pluck('vat_recoverable')->map(fn ($v) => (int) $v)->all());
        $edited = DB::table('tbl_cheque_audit')->where('cheque_id', $id)->where('action', 'Edited')->latest('id')->first();
        $this->assertStringContainsString('VAT recoverable: No (a cost) -> Yes', $edited->summary);
        $this->assertSame(20.0, round(app(VatLedger::class)->summary(self::FROM, self::TO, $this->branch)['expenses']['vat'], 2));
    }

    public function test_a_classic_cheque_without_the_field_keeps_the_vat_recoverable(): void
    {
        $fields = $this->classicFields(['saveenterexpense' => 1, 'enterexpensebranch' => $this->branch, 'exchangerateenterexpense' => 1]);
        unset($fields['vat_recoverable']);
        $this->post('/enterexpense?branch='.$this->branch, $fields)->assertRedirect('/viewexpenses');

        $this->assertSame([1, 1], DB::table('tbl_expense')->where('expense_id', $this->cheque())->orderBy('id')->pluck('vat_recoverable')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(20.0, round(app(VatLedger::class)->summary(self::FROM, self::TO, $this->branch)['expenses']['vat'], 2));
    }

    public function test_a_panel_cheque_line_with_vat_not_recoverable(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateExpense::class, ['branch' => $this->branch])
            ->set('data.branch', $this->branch)
            ->set('data.date', '2032-04-15')
            ->set('data.taxtype', 1)
            ->set('data.payment_mode', ChequePayment::BUY_AND_PAY)
            ->set('data.expense_account', $this->bank)
            ->set('data.party', $this->supplier)
            ->set('data.memo', 'EVR cheque')
            ->set('data.lines', [
                'a' => ['bank_account' => $this->rent, 'memo' => 'rent', 'subtotal' => 300, 'vat_recoverable' => true],
                'b' => ['bank_account' => $this->dinner, 'memo' => 'client dinner', 'subtotal' => 100, 'vat_recoverable' => false],
            ])
            ->call('create')
            ->assertHasNoErrors();

        $id = $this->cheque();
        $this->assertSame([1, 0], DB::table('tbl_expense')->where('expense_id', $id)->orderBy('id')->pluck('vat_recoverable')->map(fn ($v) => (int) $v)->all());
        $this->assertOnlyTheRecoverableVatCounts($id);

        // the edit page shows it again
        $lines = Livewire::test(EditExpense::class, ['record' => $id])->get('data.lines');
        $this->assertSame([true, false], array_values(array_column($lines, 'vat_recoverable')));
    }
}
