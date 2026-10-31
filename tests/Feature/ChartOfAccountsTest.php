<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\ChartOfAccounts;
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
}
