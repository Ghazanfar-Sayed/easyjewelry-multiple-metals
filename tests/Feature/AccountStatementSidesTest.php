<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AccountStatement;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Account Statement (Classic /accountstatement, panel /admin/reports/account-statement and its print): every
 * row on its accounting side, as in the General Ledger — money into a bank is a Debit, money out a Credit —
 * and the running balance is previous + debit − credit (2026-12-12; the legacy page had the two swapped).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/AccountStatementSidesTest.php
 */
class AccountStatementSidesTest extends TestCase
{
    use InsertsLegacyRows;

    private const DAY = '2026-02-10';

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2, 'classic_ui' => 1]);
        app(SiteConfig::class)->refresh();
        $this->actingAs(User::where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());

        $branch = $this->row('tbl_branch', ['name' => 'ASS Branch']);
        $this->bank = $this->row('tbl_account', ['name' => 'ASS Cash', 'branch' => $branch, 'currency' => 1, 'type' => 1, 'currency_opening_balance' => 1000]);
        $rent = $this->row('tbl_account', ['name' => 'ASS Rent', 'branch' => $branch, 'currency' => 1, 'type' => 2]);
        $base = ['branch' => $branch, 'currency' => 1, 'date' => self::DAY];

        $this->row('tbl_transaction_currency', $base + ['bank_account' => $this->bank, 'party' => 0, 'type' => 2, 'amount' => 100, 'memo' => 'ASS receive', 'created_at' => self::DAY.' 09:00:00']);
        $this->row('tbl_transaction_currency', $base + ['bank_account' => $this->bank, 'party' => 0, 'type' => 1, 'amount' => 40, 'memo' => 'ASS pay', 'created_at' => self::DAY.' 10:00:00']);
        // a cheque paid from the cash (tbl_expense.expense_account is the paying account, bank_account the one charged)
        $cheque = $this->row('tbl_expense_main', $base + ['exchangerate' => 1, 'total' => 5, 'subtotal' => 5, 'created_at' => self::DAY.' 11:00:00']);
        $this->row('tbl_expense', ['currency' => 1, 'date' => self::DAY, 'expense_id' => $cheque, 'expense_account' => $this->bank, 'bank_account' => $rent, 'party' => 0, 'total' => 5, 'subtotal' => 5, 'memo' => 'ASS cheque']);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_money_in_is_a_debit_money_out_a_credit_and_the_balance_is_debit_minus_credit(): void
    {
        $statement = AccountStatement::build($this->bank, null, '10/02/2026');
        $sides = array_map(fn (array $r) => [$r['memo'], (float) $r['currency_debit'], (float) $r['currency_credit'], (float) $r['currency_balance']], $statement['rows']);

        $this->assertSame([
            ['-', 1000.0, 0.0, 1000.0],
            ['ASS receive', 100.0, 0.0, 1100.0],
            ['ASS pay', 0.0, 40.0, 1060.0],
            ['ASS cheque', 0.0, 5.0, 1055.0],
        ], $sides);
        $this->assertEqualsWithDelta(1055, $statement['balance'][1], 0.001, 'the closing balance = opening + debits − credits');

        // the print and the panel page show the same rows
        $this->get(route('admin.print.account-statement', $this->bank).'?todate=10/02/2026')->assertOk()->assertSeeInOrder(['ASS receive', '100.00', '0.00', '1,100.00', 'ASS pay', '0.00', '40.00', '1,060.00'], false);
    }

    public function test_the_classic_page_puts_the_rows_on_the_same_sides(): void
    {
        $this->get('/accountstatement?fromdate=&todate=10/02/2026&id='.$this->bank)->assertOk()
            ->assertSeeInOrder(['ASS receive', 'currencydebit', '100.00', 'currencycredit', '0.00', 'ASS pay', 'currencydebit', '0.00', 'currencycredit', '40.00'], false)
            ->assertSee('var currencymove = Number(currencydebit) - Number(currencycredit);', false)
            ->assertSee('(1 * currencymove)', false);
    }

    public function test_a_statement_from_a_date_closes_on_its_opening_plus_the_period(): void
    {
        // money received the day before the period: part of the opening balance, not of the period
        $this->row('tbl_transaction_currency', [
            'branch' => (int) DB::table('tbl_account')->where('id', $this->bank)->value('branch'), 'currency' => 1, 'date' => '2026-02-09',
            'bank_account' => $this->bank, 'party' => 0, 'type' => 2, 'amount' => 200, 'memo' => 'ASS earlier', 'created_at' => '2026-02-09 09:00:00',
        ]);

        $statement = AccountStatement::build($this->bank, '10/02/2026', '10/02/2026');

        $this->assertEqualsWithDelta(1200, $statement['rows'][0]['currency_balance'], 0.001, 'the opening balance');
        $this->assertEqualsWithDelta(1255, end($statement['rows'])['currency_balance'], 0.001, 'the last row');
        $this->assertEqualsWithDelta(1255, $statement['balance'][1], 0.001, 'the closing balance = the last row, not the period alone (55)');

        $this->get(route('admin.print.account-statement', $this->bank).'?fromdate=10/02/2026&todate=10/02/2026')->assertOk()
            ->assertSeeInOrder(['Closing Balance', '1,255.00'], false);
        $this->get('/accountstatement?fromdate=10/02/2026&todate=10/02/2026&id='.$this->bank)->assertOk()
            ->assertSee('1,255.00', false);
    }
}
