<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\Incomes;
use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\PartyStatement;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\IncomeDocument;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Income Debit / Credit in the books (App\Support\IncomeDocument): a Debit party document debits the
 * party with its total and credits each line's income account with its subtotal and VAT Payable with its
 * VAT; a Credit party document is the exact reverse. The Trial Balance / General Ledger, the party
 * balance and statements, the account balance and statements, the P&L's other income and the daily
 * report all read it, and the Trial Balance stays balanced in the base and in a foreign currency.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IncomeLedgerTest.php
 */
class IncomeLedgerTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $customer;

    private int $income;

    private string $today;

    private float $vatRate;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2, 'classic_ui' => 1]); // Classic pages need Settings > Classic UI on

        $this->actingAs(User::where('role', 1)->firstOrFail());
        $this->today = date('Y-m-d');
        $this->vatRate = IncomeDocument::vatRate('SR');

        $this->branch = $this->row('tbl_branch', ['name' => 'INL Test Branch']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'INL Customer', 'type' => 1, 'contact_number' => 'INL-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->income = $this->row('tbl_account', ['name' => 'INL Commission', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_a_debit_document_debits_the_party_and_credits_income_and_vat_payable(): void
    {
        $id = $this->document(IncomeDocument::DEBIT_PARTY, 1000);
        $vat = 1000 * $this->vatRate / 100;

        $tb = $this->trialBalance();
        $this->assertTrue($tb['balanced'], 'the Trial Balance of the branch is balanced');
        $this->assertEqualsWithDelta(1000 + $vat, $this->tbAmount($tb, 'party:'.$this->customer), 0.001, 'Dr party with the total');
        $this->assertEqualsWithDelta(-1000, $this->tbAmount($tb, 'account:'.$this->income), 0.001, 'Cr the income account with the subtotal');
        $this->assertEqualsWithDelta(-$vat, $this->tbAmount($tb, 'vat'), 0.001, 'Cr VAT Payable with the VAT');

        $this->assertSame([['AR', 1000 + $vat, 0.0], ['AR', 0.0, 1000.0], ['AR', 0.0, $vat]], $this->ledgerLinesOf($id), 'the General Ledger lines of INCOME-'.$id);

        $this->assertEqualsWithDelta(1000 + $vat, $this->partyBalance(), 0.001, 'the party owes the total, like a sales invoice');
        $this->assertEqualsWithDelta(-1000, (float) fetchaccountbal($this->income)[1], 0.001, 'the income account is credited');
    }

    public function test_a_credit_document_is_the_exact_reverse(): void
    {
        $id = $this->document(IncomeDocument::CREDIT_PARTY, 400);
        $vat = 400 * $this->vatRate / 100;

        $tb = $this->trialBalance();
        $this->assertTrue($tb['balanced']);
        $this->assertEqualsWithDelta(-(400 + $vat), $this->tbAmount($tb, 'party:'.$this->customer), 0.001, 'Cr party with the total');
        $this->assertEqualsWithDelta(400, $this->tbAmount($tb, 'account:'.$this->income), 0.001, 'Dr the income account');
        $this->assertEqualsWithDelta($vat, $this->tbAmount($tb, 'vat'), 0.001, 'Dr VAT Payable');
        $this->assertSame([['AR - Cancel', 0.0, 400 + $vat], ['AR - Cancel', 400.0, 0.0], ['AR - Cancel', $vat, 0.0]], $this->ledgerLinesOf($id));

        $this->assertEqualsWithDelta(-(400 + $vat), $this->partyBalance(), 0.001, 'the party is owed the total back, like a sales return');
        $this->assertEqualsWithDelta(400, (float) fetchaccountbal($this->income)[1], 0.001);
    }

    public function test_foreign_currency_documents_post_at_their_own_rate_and_balance(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'INL'.substr(uniqid(), -5), 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        $this->document(IncomeDocument::DEBIT_PARTY, 1000, ['currency' => $usd, 'exchangerate' => 3.67]);
        $this->document(IncomeDocument::CREDIT_PARTY, 100, ['currency' => $usd, 'exchangerate' => 3.70], 'ZR');
        $this->document(IncomeDocument::DEBIT_PARTY, 250);
        $vat = 1000 * $this->vatRate / 100;

        $tb = $this->trialBalance();
        $this->assertTrue($tb['balanced'], 'balanced with base and foreign-currency documents');
        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.001);
        $this->assertEqualsWithDelta((1000 + $vat) * 3.67 - 100 * 3.70 + 250 * (1 + $this->vatRate / 100), $this->tbAmount($tb, 'party:'.$this->customer), 0.001);
        $this->assertEqualsWithDelta(-(1000 * 3.67 - 100 * 3.70 + 250), $this->tbAmount($tb, 'account:'.$this->income), 0.001);
        $this->assertEqualsWithDelta(-($vat * 3.67 + 250 * $this->vatRate / 100), $this->tbAmount($tb, 'vat'), 0.001, 'a zero-rated line carries no VAT');

        $ledger = app(TrialBalanceService::class)->ledger(null, $this->today, $this->branch);
        $this->assertTrue($ledger['balanced'], 'the General Ledger balances too');
    }

    public function test_the_party_balance_and_its_last_change_follow_the_documents(): void
    {
        $vat = $this->vatRate / 100;
        $this->document(IncomeDocument::DEBIT_PARTY, 1000);
        $this->assertEqualsWithDelta(1000 * (1 + $vat), $this->partyBalance(), 0.001);

        $this->document(IncomeDocument::CREDIT_PARTY, 200);
        $this->assertEqualsWithDelta(800 * (1 + $vat), $this->partyBalance(), 0.001, 'Credit party lowers what the party owes');

        // split by the creator of each document, the parts still add up to the balance
        $byCreator = PartyBalanceService::balancesByCreator([$this->customer])[$this->customer];
        $this->assertEqualsWithDelta(800 * (1 + $vat), array_sum(array_column($byCreator, 2)), 0.001);
        $this->assertArrayHasKey((int) auth()->id(), $byCreator, 'the movement belongs to its creator');

        $this->assertArrayHasKey($this->customer, PartyBalanceService::lastChanges([$this->customer]), 'Party Balances shows when it last changed');
    }

    public function test_the_party_statements_show_each_document_on_its_side(): void
    {
        $debit = $this->document(IncomeDocument::DEBIT_PARTY, 1000, ['reference' => 'INL-REF-1']);
        $credit = $this->document(IncomeDocument::CREDIT_PARTY, 200);
        $vat = $this->vatRate / 100;

        $this->get('/partystatement?id='.$this->customer)->assertOk()
            ->assertSee('Income Debit')->assertSee('Income Credit')
            ->assertSee(IncomeDocument::number($debit))->assertSee(IncomeDocument::number($credit))
            ->assertSee('INL-REF-1')
            ->assertSee(url('/editincome?id='.$debit), false);

        $rows = (new ReflectionMethod(PartyStatement::class, 'ledgerRows'))->invoke(null, $this->customer, ['1970-01-01', $this->today], 0.0, 2, []);
        $rows = collect($rows)->keyBy('doc_id');
        $this->assertSame('Income Debit', $rows[IncomeDocument::number($debit)]['type']);
        $this->assertEqualsWithDelta(1000 * (1 + $vat), $rows[IncomeDocument::number($debit)]['currency_debit'], 0.001);
        $this->assertEqualsWithDelta(0, $rows[IncomeDocument::number($debit)]['currency_credit'], 0.001);
        $this->assertSame('Income Credit', $rows[IncomeDocument::number($credit)]['type']);
        $this->assertEqualsWithDelta(200 * (1 + $vat), $rows[IncomeDocument::number($credit)]['currency_credit'], 0.001);
        $this->assertNotEmpty($rows[IncomeDocument::number($credit)]['edit_url']);
    }

    public function test_the_account_statement_and_the_profit_and_loss_show_the_income(): void
    {
        $debit = $this->document(IncomeDocument::DEBIT_PARTY, 1000);
        $this->document(IncomeDocument::CREDIT_PARTY, 300);

        $pnl = app(TradingProfitService::class)->summary(null, $this->today, $this->branch);
        $this->assertEqualsWithDelta(700, $pnl['other_income'], 0.001, 'other income: 1,000 charged less 300 given back, VAT-free');

        $this->get('/accountstatement?id='.$this->income)->assertOk()
            ->assertSee(IncomeDocument::number($debit))->assertSee('Income Debit')->assertSee('INL Customer');

        $rows = collect((new ReflectionMethod(AccountStatement::class, 'ledgerRows'))->invoke(null, $this->income, ['1970-01-01', $this->today]));
        // legacy sides before the page swaps them (money in = credit): an income credit is currency_debit here
        $this->assertEqualsWithDelta(1000, $rows->firstWhere('doc_id', IncomeDocument::number($debit))['currency_debit'], 0.001);
    }

    public function test_the_daily_report_lists_the_documents(): void
    {
        $id = $this->document(IncomeDocument::DEBIT_PARTY, 500, ['memo' => 'INL daily memo']);

        $this->get('/dailyreport?branch='.$this->branch)->assertOk()
            ->assertSee('Income Debit / Credit')->assertSee(IncomeDocument::number($id))->assertSee('INL daily memo');

        $rows = Incomes::rows([$this->today, $this->today], $this->branch);
        $this->assertCount(2, $rows, 'the document and the total');
        $this->assertStringContainsString(IncomeDocument::number($id), $rows[0]['id']);
    }

    // ------------------------------------------------------------------ helpers

    /** Save a one-line document on the test income account; returns its id. */
    private function document(int $direction, float $subtotal, array $header = [], string $vatCode = 'SR'): int
    {
        return IncomeDocument::save($header + [
            'date' => $this->today, 'party' => $this->customer, 'direction' => $direction, 'currency' => 1, 'exchangerate' => 1,
            'reference' => '', 'memo' => 'INL test', 'branch' => $this->branch,
        ], [['account' => $this->income, 'memo' => 'fee', 'subtotal' => $subtotal, 'vat_code' => $vatCode]], (int) auth()->id());
    }

    private function partyBalance(): float
    {
        BalanceCache::flush();

        return (float) fetchpartbal($this->customer)[2];
    }

    private function trialBalance(): array
    {
        BalanceCache::flush();

        return app(TrialBalanceService::class)->build(null, $this->today, $this->branch, true);
    }

    /** A Trial Balance line as a signed amount (Debit +, Credit −). */
    private function tbAmount(array $tb, string $key): float
    {
        $row = collect($tb['rows'])->firstWhere('key', $key);
        $this->assertNotNull($row, 'the Trial Balance has a '.$key.' line');

        return (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0);
    }

    /**
     * The General Ledger lines of a document, party then income account then VAT Payable:
     * [source type, debit, credit] rounded to 6 places.
     *
     * @return list<array{0: string, 1: float, 2: float}>
     */
    private function ledgerLinesOf(int $id): array
    {
        $order = ['party' => 0, 'account' => 1, 'vat' => 2];
        $lines = [];
        foreach (app(TrialBalanceService::class)->ledger(null, $this->today, $this->branch)['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if ($line['transaction_id'] === 'INCOME-'.$id) {
                    $kind = $account['name'] === 'VAT Payable' ? 'vat' : (str_contains((string) $account['name'], 'INL Commission') ? 'account' : 'party');
                    $lines[$order[$kind]] = [(string) $line['source_type'], round((float) $line['debit'], 6), round((float) $line['credit'], 6)];
                }
            }
        }
        ksort($lines);

        return array_values($lines);
    }
}
