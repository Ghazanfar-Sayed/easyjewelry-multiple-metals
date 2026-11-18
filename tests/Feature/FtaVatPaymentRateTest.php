<?php

namespace Tests\Feature;

use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionCurrencies\Pages\ViewTransactionCurrency;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\BalanceCache;
use App\Support\PaymentRate;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.5 (F11): a VAT payment to / refund from the FTA in a foreign currency is converted at
 * the payment's own rate (tbl_transaction_currency.exchangerate, App\Support\PaymentRate), not at the
 * currency's current rate; a payment without a stored rate keeps the old behaviour. The VAT on
 * documents — and every VAT return box — stays at the document's rate (the date of supply).
 *
 * A currency of its own (RTX, today 3.75), a branch and dates of their own (May 2034):
 *   invoice     1000 + 50 VAT RTX at the document's rate 3.50   → VAT 175 AED
 *   VAT paid    40 RTX, the payment's rate 3.60                 → 144 AED (150 at today's rate)
 *   VAT refund  4 RTX, no stored rate                           → 15 AED at today's rate
 *   balance     175 − 144 + 15 = 46 due
 *
 * The Exchange Rate field of Enter / Edit Transaction (user decision 2026-11-18): prefilled with the
 * currency's rate, editable, 1 for AED, above 0; the typed rate is the one saved, shown and audited.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaVatPaymentRateTest.php
 */
class FtaVatPaymentRateTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2034-05-15';

    private const FROM = '2034-05-01';

    private const TO = '2034-05-31';

    private User $admin;

    private int $branch;

    private int $currency;

    private int $bank;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->branch = $this->row('tbl_branch', ['name' => 'Rate Branch']);
        $this->currency = $this->row('tbl_currency', ['currency_abbreviation' => 'RTX', 'exchange_rate' => 3.75, 'primary_currency' => 0]);
        $customer = $this->customer = $this->row('tbl_party', ['party_name' => 'Rate Customer', 'type' => 1, 'contact_number' => '0512', 'currency' => $this->currency, 'branch' => $this->branch]);
        $this->bank = $this->row('tbl_account', ['name' => 'Rate RTX Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => $this->currency, 'branch' => $this->branch]);

        $invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => self::DATE, 'party' => $customer, 'currency' => $this->currency, 'exchangerate' => 3.5, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'description' => 'Rate ring', 'quantity' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 0, 'vat_code' => 'SR', 'vat_rate' => 5, 'branch' => $this->branch]);

        $this->row('tbl_transaction_currency', ['type' => 1, 'party' => 0, 'amount' => 40, 'currency' => $this->currency, 'exchangerate' => 3.6, 'method' => 1, 'bank_account' => $this->bank, 'date' => self::DATE, 'branch' => $this->branch]);
        $this->row('tbl_transaction_currency', ['type' => 2, 'party' => 0, 'amount' => 4, 'currency' => $this->currency, 'exchangerate' => null, 'method' => 1, 'bank_account' => $this->bank, 'date' => self::DATE, 'branch' => $this->branch]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_vat_paid_and_received_count_at_the_payments_rate(): void
    {
        $summary = app(VatLedger::class)->summary(self::DATE, self::DATE, $this->branch);

        $this->assertSame(175.0, round($summary['sales']['vat'], 2), 'the document\'s rate, 3.50');
        $this->assertSame(144.0, round($summary['paid'], 2), 'the payment\'s rate, 3.60 (not today\'s 3.75: 150)');
        $this->assertSame(15.0, round($summary['received'], 2), 'no stored rate: today\'s rate, as before');
        $this->assertSame(46.0, round($summary['balance'], 2));

        $paid = app(VatRegisterService::class)->report('paid', self::DATE, self::DATE, $this->branch);
        $this->assertSame(144.0, round($paid['totals']['net']['amount'], 2));
        $this->assertStringContainsString('RTX @ 3.6', $paid['rows'][0]['original'] ?? collect($paid['rows'])->first()['original']);
    }

    public function test_the_five_vat_balances_agree_and_the_books_balance(): void
    {
        $ledger = app(VatLedger::class);
        $money = fn (float $v): string => number_format($v, (int) cfg('amount_accuracy'));
        $this->assertSame(46.0, round($ledger->balance(self::DATE, self::DATE, $this->branch), 2));

        // VAT Report, Assets & Liabilities, Company Balance Sheet: the period and branch
        $this->get('/vatreport?fromdate=15/05/2034&todate=15/05/2034&branch='.$this->branch)->assertOk()->assertSee($money(46));
        $this->get('/assetsandliabilities?fromdate=15/05/2034&todate=15/05/2034&branch='.$this->branch)->assertOk()->assertSee($money(46));
        $this->get('/companybalancesheetreport?fromdate=15/05/2034&todate=15/05/2034&branch='.$this->branch)->assertOk()->assertSee($money(46));
        // Chart of Accounts (every branch, negative while due) and Balance Sheet (from the beginning)
        $this->get('/chartofaccounts?fromdate=2034-05-15&todate=2034-05-15')->assertOk()->assertSee($money(-1 * $ledger->balance(self::DATE, self::DATE)));
        $this->get('/balancesheet1?todate=15/05/2034')->assertOk()->assertSee($money(-1 * $ledger->balance(null, self::DATE)));

        // Trial Balance: VAT Payable is the same balance; the two rates' difference is an exchange difference
        $trial = app(TrialBalanceService::class)->build(self::DATE, self::DATE, $this->branch);
        $line = fn (string $label) => collect($trial['rows'])->firstWhere('label', $label);
        $this->assertSame(46.0, round((float) ($line('VAT Payable')['credit'] ?? 0) - (float) ($line('VAT Payable')['debit'] ?? 0), 2));
        $this->assertSame(6.0, round((float) ($line('Exchange Difference')['debit'] ?? 0), 2), '40 × (3.75 − 3.60)');
        $this->assertTrue($trial['balanced']);

        // General Ledger: the same, posting by posting
        $gl = app(TrialBalanceService::class)->ledger(self::DATE, self::DATE, $this->branch);
        $this->assertTrue($gl['balanced']);
        $this->assertSame(-46.0, round(collect($gl['accounts'])->firstWhere('id', '2200')['closing'], 2));
    }

    public function test_the_vat_return_boxes_stay_at_the_documents_rate(): void
    {
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);

        $this->assertSame([3500.0, 175.0], [round($return['boxes']['8']['amount'], 2), round($return['boxes']['8']['vat'], 2)], '1000 and 50 RTX at the document\'s 3.50');

        // a new currency rate moves nothing on the return
        DB::table('tbl_currency')->where('id', $this->currency)->update(['exchange_rate' => 4.0]);
        $this->assertSame(175.0, round(app(VatReturnService::class)->compute(self::FROM, self::TO)['boxes']['8']['vat'], 2));
        // ... nor VAT Paid; only the payment without a rate follows it (4 × 4.00)
        $summary = app(VatLedger::class)->summary(self::DATE, self::DATE, $this->branch);
        $this->assertSame([144.0, 16.0], [round($summary['paid'], 2), round($summary['received'], 2)]);
    }

    public function test_both_uis_store_the_rate_and_an_edit_keeps_it(): void
    {
        // Classic Enter / Edit
        $this->post('/entertransactionc?branch='.$this->branch, [
            'saveentertransaction' => 1, 'type' => 1, 'method' => 1, 'date' => '15/05/2034', 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 10, 'memo' => 'Rate classic', 'entertransactioncbranch' => $this->branch,
            'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '',
        ])->assertRedirect();
        $classic = DB::table('tbl_transaction_currency')->where('memo', 'Rate classic')->first();
        $this->assertEqualsWithDelta(3.75, (float) $classic->exchangerate, 0.0001);

        DB::table('tbl_currency')->where('id', $this->currency)->update(['exchange_rate' => 3.8]);
        $edit = fn (int $currency) => $this->post('/edittransactionc?id='.$classic->id, [
            'saveedittransaction' => 1, 'type' => 1, 'method' => 1, 'date' => '15/05/2034', 'party' => 0, 'currency' => $currency,
            'bank_account' => $this->bank, 'amount' => 12, 'memo' => 'Rate classic', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '',
        ])->assertRedirect();
        $edit($this->currency);
        $this->assertEqualsWithDelta(3.75, (float) DB::table('tbl_transaction_currency')->where('id', $classic->id)->value('exchangerate'), 0.0001, 'the same currency keeps its rate');
        $edit(1);
        $this->assertEqualsWithDelta(1.0, (float) DB::table('tbl_transaction_currency')->where('id', $classic->id)->value('exchangerate'), 0.0001, 'another currency takes its rate');

        // Filament Enter / Edit
        $record = TransactionCurrencyActions::store([
            'branch' => $this->branch, 'type' => 1, 'method' => 1, 'date' => self::DATE, 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 20, 'memo' => 'Rate panel', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => null,
        ]);
        $this->assertEqualsWithDelta(3.8, (float) $record->fresh()->exchangerate, 0.0001);

        DB::table('tbl_currency')->where('id', $this->currency)->update(['exchange_rate' => 3.9]);
        TransactionCurrencyActions::update($record->fresh(), [
            'type' => 1, 'method' => 1, 'date' => self::DATE, 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 25, 'memo' => 'Rate panel', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => null,
        ]);
        $this->assertEqualsWithDelta(3.8, (float) $record->fresh()->exchangerate, 0.0001);

        $this->assertSame(1.0, PaymentRate::current(1));
        $this->assertSame(2.5, PaymentRate::of(null, 2.5));
        $this->assertSame(3.6, PaymentRate::of(3.6, 2.5));
    }

    /** The Classic Enter Transaction post (a VAT payment: no party) with the Exchange Rate field. */
    private function classicEnter(array $overrides = []): TestResponse
    {
        return $this->post('/entertransactionc?branch='.$this->branch, array_merge([
            'saveentertransaction' => 1, 'type' => 1, 'method' => 1, 'date' => '15/05/2034', 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 100, 'memo' => 'Typed classic', 'entertransactioncbranch' => $this->branch,
            'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '', 'exchangerate' => '3.55',
        ], $overrides));
    }

    public function test_a_typed_rate_is_saved_and_used_by_vat_paid_and_received_in_both_uis(): void
    {
        // Classic: 100 RTX paid at the typed 3.55 (today's rate is 3.75) → 355 AED of VAT paid
        $this->classicEnter()->assertRedirect();
        $classic = DB::table('tbl_transaction_currency')->where('memo', 'Typed classic')->first();
        $this->assertEqualsWithDelta(3.55, (float) $classic->exchangerate, 1e-9);

        // Filament: 10 RTX refunded at the typed 3.65 → 36.50 AED of VAT received
        $record = TransactionCurrencyActions::store([
            'branch' => $this->branch, 'type' => 2, 'method' => 1, 'date' => self::DATE, 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 10, 'memo' => 'Typed panel', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => null,
            'exchangerate' => '3.65',
        ]);
        $this->assertEqualsWithDelta(3.65, (float) $record->fresh()->exchangerate, 1e-9);

        $summary = app(VatLedger::class)->summary(self::DATE, self::DATE, $this->branch);
        $this->assertSame(499.0, round($summary['paid'], 2), '144 + 100 × 3.55');
        $this->assertSame(51.5, round($summary['received'], 2), '15 + 10 × 3.65');

        $paid = app(VatRegisterService::class)->report('paid', self::DATE, self::DATE, $this->branch);
        $this->assertSame(499.0, round($paid['totals']['net']['amount'], 2));
        $this->assertTrue(app(TrialBalanceService::class)->build(self::DATE, self::DATE, $this->branch)['balanced']);

        // no rate posted (an older caller): today's rate, as before
        $this->classicEnter(['memo' => 'Untyped classic', 'exchangerate' => null])->assertRedirect();
        $this->assertEqualsWithDelta(3.75, (float) DB::table('tbl_transaction_currency')->where('memo', 'Untyped classic')->value('exchangerate'), 1e-9);
    }

    public function test_aed_is_always_one_and_a_rate_of_zero_or_less_is_refused(): void
    {
        // AED: whatever is posted, the rate is 1
        $this->classicEnter(['currency' => 1, 'memo' => 'Aed classic', 'exchangerate' => '3.67'])->assertRedirect();
        $this->assertSame(1.0, (float) DB::table('tbl_transaction_currency')->where('memo', 'Aed classic')->value('exchangerate'));
        $this->assertSame(1.0, PaymentRate::forSave(1, null, '3.67'));
        $this->assertNull(PaymentRate::error('0', 1));

        // ≤ 0 and not a number: refused, nothing saved
        foreach (['0', '-1.5', 'abc'] as $bad) {
            $this->classicEnter(['memo' => 'Bad '.$bad, 'exchangerate' => $bad])->assertRedirect()->assertSessionHas('swal');
            $this->assertFalse(DB::table('tbl_transaction_currency')->where('memo', 'Bad '.$bad)->exists(), $bad.' refused');
        }
        $this->assertSame('The exchange rate must be above 0.', PaymentRate::error('0', $this->currency));
        $this->assertSame('The exchange rate must be above 0.', PaymentRate::error('-2', $this->currency));
        $this->assertNull(PaymentRate::error(null, $this->currency), 'not posted: an older caller');

        // the edit page refuses it too
        $id = (int) DB::table('tbl_transaction_currency')->where('memo', 'Aed classic')->value('id');
        $this->post('/edittransactionc?id='.$id, [
            'saveedittransaction' => 1, 'type' => 1, 'method' => 1, 'date' => '15/05/2034', 'party' => 0, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 5, 'memo' => 'Aed classic', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '', 'exchangerate' => '0',
        ])->assertRedirect()->assertSessionHas('swal');
        $this->assertSame(1, (int) DB::table('tbl_transaction_currency')->where('id', $id)->value('currency'), 'unchanged');

        // Filament: the form refuses 0
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch])
            ->fillForm(['type' => 2, 'method' => 1, 'date' => self::DATE, 'party' => $this->customer])
            ->fillForm(['bank_account' => $this->bank, 'amount' => 10, 'memo' => 'Zero panel', 'exchangerate' => 0])
            ->callMountedAction()
            ->assertHasFormErrors(['exchangerate']);
        $this->assertFalse(DB::table('tbl_transaction_currency')->where('memo', 'Zero panel')->exists());
    }

    public function test_the_forms_prefill_the_rate_and_aed_is_read_only(): void
    {
        $rate = InvoiceMath::fmtRate(3.75);
        $one = InvoiceMath::fmtRate(1);

        // Classic: today's rates for the page's JS; the field starts at 1, read-only
        $this->get('/entertransactionc?branch='.$this->branch)->assertOk()
            ->assertSee('name="exchangerate"', false)
            ->assertSee('"'.$this->currency.'":3.75', false)
            ->assertSee('function refreshPaymentRate', false);

        // Filament: the party brings its currency and the currency's rate; FTA (AED) → 1
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch])
            ->assertSchemaStateSet(['exchangerate' => $one])
            ->fillForm(['party' => $this->customer])
            ->assertSchemaStateSet(['currency' => $this->currency, 'exchangerate' => $rate])
            ->fillForm(['exchangerate' => '3.6'])
            ->fillForm(['party' => $this->customer])
            ->assertSchemaStateSet(['exchangerate' => '3.6'])
            ->fillForm(['party' => 0])
            ->assertSchemaStateSet(['currency' => 1, 'exchangerate' => $one])
            ->fillForm(['party' => $this->customer])
            ->assertSchemaStateSet(['exchangerate' => $rate])
            ->fillForm(['type' => 2, 'method' => 1, 'date' => self::DATE, 'bank_account' => $this->bank, 'amount' => 50, 'memo' => 'Prefill panel', 'exchangerate' => '3.7'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertEqualsWithDelta(3.7, (float) DB::table('tbl_transaction_currency')->where('memo', 'Prefill panel')->value('exchangerate'), 1e-9);
    }

    public function test_an_edit_shows_keeps_or_changes_the_rate_and_the_audit_records_it(): void
    {
        $accuracy = (int) cfg('exchange_rate_accuracy', 4);

        // Classic: the edit page shows the stored rate; posted unchanged it stays, a new one is saved
        $this->classicEnter(['party' => $this->customer, 'memo' => 'Edit classic', 'exchangerate' => '3.61'])->assertRedirect();
        $id = (int) DB::table('tbl_transaction_currency')->where('memo', 'Edit classic')->value('id');
        $this->get('/edittransactionc?id='.$id)->assertOk()->assertSee("getAutoNumericElement('#exchangerate').set(".InvoiceMath::fmtRate(3.61).')', false);
        $this->get('/viewtransactionc?id='.$id)->assertOk()->assertSee('value="'.InvoiceMath::fmtRate(3.61).'"', false);

        DB::table('tbl_currency')->where('id', $this->currency)->update(['exchange_rate' => 3.9]);
        $edit = fn (string $rate) => $this->post('/edittransactionc?id='.$id, [
            'saveedittransaction' => 1, 'type' => 1, 'method' => 1, 'date' => '15/05/2034', 'party' => $this->customer, 'currency' => $this->currency,
            'bank_account' => $this->bank, 'amount' => 100, 'memo' => 'Edit classic', 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '', 'exchangerate' => $rate,
        ])->assertRedirect();
        $edit('3.61');
        $this->assertEqualsWithDelta(3.61, (float) DB::table('tbl_transaction_currency')->where('id', $id)->value('exchangerate'), 1e-9, 'kept, not the new 3.90');
        $this->assertSame(0, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Edited')->count(), 'nothing changed');
        $edit('3.58');
        $this->assertEqualsWithDelta(3.58, (float) DB::table('tbl_transaction_currency')->where('id', $id)->value('exchangerate'), 1e-9);

        $audit = DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Edited')->first();
        $change = collect(json_decode($audit->changes_json, true))->firstWhere('field', 'Exchange rate');
        $this->assertSame([number_format(3.61, $accuracy), number_format(3.58, $accuracy)], [$change['before'] ?? null, $change['after'] ?? null]);
        $added = json_decode(DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Added')->value('snapshot_json'), true);
        $this->assertEqualsWithDelta(3.61, (float) $added['exchange_rate'], 1e-9);

        // Filament: the edit modal shows the stored rate; a typed one is saved and audited
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction(TestAction::make('edit')->table($id))
            ->assertSchemaStateSet(['currency' => $this->currency, 'exchangerate' => InvoiceMath::fmtRate(3.58)])
            ->fillForm(['exchangerate' => '3.66'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertEqualsWithDelta(3.66, (float) DB::table('tbl_transaction_currency')->where('id', $id)->value('exchangerate'), 1e-9);
        $this->assertSame(2, DB::table('tbl_transaction_currency_audit')->where('transaction_currency_id', $id)->where('action', 'Edited')->count());

        // the panel's view page shows it; a payment saved before the rate was kept shows today's
        Livewire::test(ViewTransactionCurrency::class, ['record' => $id])->assertSee(InvoiceMath::fmtRate(3.66));
        $old = (int) DB::table('tbl_transaction_currency')->where('party', 0)->where('type', 2)->where('branch', $this->branch)->whereNull('exchangerate')->value('id');
        Livewire::test(ViewTransactionCurrency::class, ['record' => $old])->assertSee(InvoiceMath::fmtRate(3.9))->assertSee('saved before the rate was kept');
        $this->assertSame(InvoiceMath::fmtRate(3.9), PaymentRate::fieldValue($this->currency, null));
    }
}
