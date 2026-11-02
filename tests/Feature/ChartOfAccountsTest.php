<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Models\Account;
use App\Models\PartyType;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Chart of Accounts with no From date shows the whole balance up to the To date, openings
 * included. With a From date it keeps the legacy reading: what accounts moved since that date.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ChartOfAccountsTest.php
 */
class ChartOfAccountsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $bank;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Chart Test Branch']);

        // a bank opening of 1,000 and a receipt of 200 on 1 March, from a customer with a debit opening of 500
        $this->bank = $this->row('tbl_account', [
            'name' => 'Chart Test Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 1000, 'opening_editor' => 1,
        ]);
        $this->customer = $this->row('tbl_party', [
            'party_name' => 'Chart Customer', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501239999',
            'currency_opening_balance' => 500, 'currency_opening_creditdebit' => 1,
        ]);
        $this->row('tbl_transaction_currency', [
            'date' => '2026-03-01', 'type' => 2, 'party' => $this->customer, 'bank_account' => $this->bank, 'amount' => 200, 'branch' => $this->branch, 'currency' => 1,
        ]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    /** @return array<string, mixed>|null */
    private function bankRow(?string $from, ?string $to): ?array
    {
        BalanceCache::flush();

        return collect((new ChartOfAccounts)->rows($from, $to, false))->first(fn ($r) => (int) ($r['_id'] ?? 0) === $this->bank);
    }

    /** The Party Balance row against every non-partner party's own balance on that date. */
    private function assertPartyRowIsAt(string $date, ?string $from, ?string $to): void
    {
        BalanceCache::flush();

        $row = collect((new ChartOfAccounts)->rows($from, $to, false))->first(fn ($r) => str_contains((string) ($r['name'] ?? ''), 'Party Balance (AED)'));

        $expected = 0.0;
        foreach (DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get(['id', 'currency']) as $party) {
            $balance = (float) fetchpartbal($party->id, $date)[2];
            $expected += $balance * (float) DB::table('tbl_currency')->where('id', $party->currency)->value('exchange_rate');
        }

        $this->assertStringContainsString(number_format($expected, (int) cfg('amount_accuracy')), strip_tags((string) $row['balance']));
    }

    public function test_with_no_dates_an_account_shows_its_opening_and_what_moved(): void
    {
        $this->assertStringContainsString('1,200.00', strip_tags((string) $this->bankRow(null, null)['balance']));
    }

    public function test_an_account_holding_only_an_opening_is_listed(): void
    {
        DB::table('tbl_transaction_currency')->where('bank_account', $this->bank)->delete();

        $this->assertStringContainsString('1,000.00', strip_tags((string) $this->bankRow(null, null)['balance']));
    }

    public function test_a_to_date_stops_before_later_movements_but_keeps_the_opening(): void
    {
        $this->assertStringContainsString('1,000.00', strip_tags((string) $this->bankRow(null, '2026-02-28')['balance']));
    }

    public function test_a_from_date_keeps_the_legacy_reading_of_what_moved_since(): void
    {
        $row = $this->bankRow('2026-02-01', '2026-12-31');

        $this->assertStringContainsString('200.00', strip_tags((string) $row['balance']));
        $this->assertStringNotContainsString('1,200.00', strip_tags((string) $row['balance']));
    }

    public function test_with_no_from_date_parties_count_up_to_the_to_date(): void
    {
        $this->assertPartyRowIsAt('2026-12-31', null, '2026-12-31');
        $this->assertPartyRowIsAt('2026-02-28', null, '2026-02-28');
    }

    public function test_with_a_from_date_parties_keep_the_legacy_date(): void
    {
        $this->assertPartyRowIsAt('2026-02-01', '2026-02-01', '2026-12-31');
    }

    /** The row of the test bank on the Classic page. One request per test: the controller keeps its figures on itself. */
    private function classicRow(string $url): string
    {
        return (string) collect($this->get($url)->assertOk()->viewData('rows'))
            ->first(fn (string $html) => str_contains($html, 'Chart Test Bank'));
    }

    public function test_the_classic_page_with_no_dates_shows_the_whole_balance(): void
    {
        $this->assertStringContainsString('1,200.00', $this->classicRow('/chartofaccounts'));
    }

    public function test_the_classic_page_with_a_from_date_shows_what_moved_since(): void
    {
        $row = $this->classicRow('/chartofaccounts?fromdate=01/02/2026&todate=31/12/2026');

        $this->assertStringContainsString('200.00', $row);
        $this->assertStringNotContainsString('1,200.00', $row);
    }

    /** @return array<array<string, mixed>> */
    private function typeRows(int|string|null $type, ?string $from = null, ?string $to = null): array
    {
        BalanceCache::flush();

        return (new ChartOfAccounts)->rows($from, $to, false, $type);
    }

    private function bankAccount(string $name): int
    {
        return $this->row('tbl_account', [
            'name' => $name, 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 50, 'opening_edit_date' => '2026-01-15', 'opening_editor' => 1,
        ]);
    }

    public function test_a_type_filter_shows_that_type_with_its_total_and_no_grand_total(): void
    {
        $this->row('tbl_account', [
            'name' => 'Chart Test Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 75, 'opening_editor' => 1,
        ]);

        $names = array_map(fn ($r) => strip_tags((string) $r['name']), $this->typeRows(1));

        $this->assertContains('Chart Test Bank (AED)', array_map(fn ($n) => str_replace(['(د.إ)'], '(AED)', $n), $names));
        $this->assertContains('Total Bank', $names);
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'Chart Test Rent')), 'another type is left out');
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'Party Balance') || str_contains($n, 'VAT')), 'so are the other sections');
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'GRAND TOTAL')), 'one type is not the grand total');

        $expense = array_map(fn ($r) => strip_tags((string) $r['name']), $this->typeRows('2'));
        $this->assertNotEmpty(array_filter($expense, fn ($n) => str_contains($n, 'Chart Test Rent')));
        $this->assertContains('Total Expense', $expense);
    }

    public function test_the_party_section_can_be_chosen_on_its_own(): void
    {
        $names = array_map(fn ($r) => strip_tags((string) $r['name']), $this->typeRows(Account::CHART_PARTY));

        $this->assertContains('Party Balance (AED)', $names);
        $this->assertEmpty(array_filter($names, fn ($n) => str_contains($n, 'Chart Test Bank')));
    }

    public function test_an_unknown_type_shows_the_whole_report(): void
    {
        foreach (['', 'nonsense', 10, null] as $type) {
            $names = array_map(fn ($r) => strip_tags((string) $r['name']), $this->typeRows($type));

            $this->assertContains('GRAND TOTAL (without capital)', $names);
        }
    }

    public function test_accounts_of_a_type_run_newest_movement_first(): void
    {
        $older = $this->bankAccount('Chart Older Bank');
        $newer = $this->bankAccount('Chart Newer Bank');
        $sameDay = $this->bankAccount('Chart Same Day Bank');
        $never = $this->bankAccount('Chart Opening Only Bank');

        $this->row('tbl_transaction_currency', [
            'date' => '2026-04-01', 'type' => 2, 'party' => $this->customer, 'bank_account' => $older, 'amount' => 10,
            'branch' => $this->branch, 'currency' => 1, 'created_at' => '2026-04-01 09:30:00',
        ]);
        $this->row('tbl_transaction_currency', [
            'date' => '2026-05-01', 'type' => 2, 'party' => $this->customer, 'bank_account' => $sameDay, 'amount' => 10,
            'branch' => $this->branch, 'currency' => 1, 'created_at' => '2026-05-01 08:00:00',
        ]);
        $this->row('tbl_transaction_currency', [
            'date' => '2026-05-01', 'type' => 2, 'party' => $this->customer, 'bank_account' => $newer, 'amount' => 10,
            'branch' => $this->branch, 'currency' => 1, 'created_at' => '2026-05-01 14:45:00',
        ]);

        $rows = collect($this->typeRows(1))->filter(fn ($r) => isset($r['_id']))->values();
        $order = $rows->pluck('_id')->map(fn ($id) => (int) $id)->all();

        $this->assertLessThan(array_search($sameDay, $order), array_search($newer, $order), 'the time decides within a day');
        $this->assertLessThan(array_search($older, $order), array_search($sameDay, $order), 'the date decides first');
        $this->assertLessThan(array_search($never, $order), array_search($older, $order));

        $this->assertSame('01/05/2026 02:45 PM', $rows->firstWhere('_id', $newer)['last_movement']);
        $this->assertSame('15/01/2026', $rows->firstWhere('_id', $never)['last_movement'], 'an opening alone shows the day it was entered');
    }

    public function test_a_movement_needs_to_fall_inside_the_dates_of_the_balance(): void
    {
        $bank = collect($this->typeRows(1, null, '2026-02-28'))->firstWhere('_id', $this->bank);
        $this->assertNotSame('01/03/2026', $bank['last_movement'], 'the March receipt is after the To date');

        $bank = collect($this->typeRows(1, '2026-02-01', '2026-12-31'))->firstWhere('_id', $this->bank);
        $this->assertStringStartsWith('01/03/2026', $bank['last_movement'].'');
    }

    public function test_a_document_entered_after_its_date_shows_no_time(): void
    {
        DB::table('tbl_transaction_currency')->where('bank_account', $this->bank)->update(['created_at' => '2026-03-09 16:00:00']);

        $this->assertSame('01/03/2026', collect($this->typeRows(1))->firstWhere('_id', $this->bank)['last_movement']);
    }

    public function test_a_journal_with_a_party_on_that_side_is_not_a_movement_of_the_account(): void
    {
        $bank = $this->bankAccount('Chart Journal Bank');

        $this->row('tbl_journal', [
            'date' => '2026-06-01', 'from_account' => $bank, 'from_party' => $this->customer, 'to_account' => 0, 'to_party' => 0,
            'amount' => 5, 'branch' => $this->branch, 'currency' => 1,
        ]);

        $this->assertSame('15/01/2026', collect($this->typeRows(1))->firstWhere('_id', $bank)['last_movement']);
    }

    public function test_the_classic_page_filters_by_type_and_shows_the_date_column(): void
    {
        DB::table('tbl_transaction_currency')->where('bank_account', $this->bank)->update(['created_at' => '2026-03-01 11:05:00']);

        $response = $this->get('/chartofaccounts?accounttype=1')->assertOk()
            ->assertSee('Last Movement Date &amp; Time', false)
            ->assertSee('<option value="1" selected', false)
            ->assertSee('accounttype=1', false)
            ->assertDontSee('GRAND TOTAL')
            ->assertDontSee('Total Party Balance');

        $bank = (string) collect($response->viewData('rows'))->first(fn (string $html) => str_contains($html, 'Chart Test Bank'));
        $this->assertStringContainsString('01/03/2026 11:05 AM', $bank);

        // every row carries the same seven cells, or DataTables refuses the table
        foreach ($response->viewData('rows') as $html) {
            $this->assertSame(7, substr_count($html, '<td'), $html);
        }
    }

    public function test_the_classic_page_with_no_type_keeps_the_grand_total_on_seven_cells(): void
    {
        $response = $this->get('/chartofaccounts')->assertOk()->assertSee('GRAND TOTAL (without capital)');

        foreach ($response->viewData('rows') as $html) {
            $this->assertSame(7, substr_count($html, '<td'), $html);
        }
    }
}
