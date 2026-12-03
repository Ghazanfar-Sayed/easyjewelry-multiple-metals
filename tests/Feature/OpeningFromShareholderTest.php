<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Filament\Pages\Openings\PartyOpenings;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Models\Account;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A party or account opening names a shareholder in its "From", like a metal opening: the
 * shareholder takes the other side, in every report that adds up a party (balance, Shareholders
 * account, statement, Trial Balance, gold sheet, Balance Sheet). Without one its other side stays
 * on Opening Balance Equity.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/OpeningFromShareholderTest.php
 */
class OpeningFromShareholderTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private int $customer;

    private int $bank;

    private int $usd;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Opening From Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->customer = $this->row('tbl_party', [
            'party_name' => 'From Customer', 'contact_number' => '0507770001', 'type' => PartyType::RETAIL, 'currency' => 1, 'branch' => $this->branch,
        ]);
        $this->bank = $this->row('tbl_account', [
            'name' => 'From Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
        ]);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'FUS', 'exchange_rate' => 3.5]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    /** 1,000 AED and 10 g on the customer; debit (1) by default. */
    private function partyOpening(int $side = 1, ?int $from = null, float $money = 1000, float $metal = 10, ?int $party = null): void
    {
        DB::table('tbl_party')->where('id', $party ?? $this->customer)->update([
            'currency_opening_balance' => $money, 'currency_opening_creditdebit' => $side,
            'metal_opening_balance' => $metal, 'metal_opening_creditdebit' => $side,
            'opening_from_party' => $from ?? $this->shareholder, 'opening_editor' => $this->admin->userid, 'opening_edit_date' => '2026-02-01',
        ]);
        BalanceCache::flush();
    }

    private function accountOpening(float $amount, ?int $from = null, ?int $account = null): void
    {
        DB::table('tbl_account')->where('id', $account ?? $this->bank)->update([
            'currency_opening_balance' => $amount, 'opening_from_party' => $from ?? $this->shareholder,
            'opening_editor' => $this->admin->userid, 'opening_edit_date' => '2026-02-01',
        ]);
        BalanceCache::flush();
    }

    private function trialBalanceLine(string $label, ?array $report = null): float
    {
        $report ??= (new TrialBalanceService)->build(null, null, $this->branch);
        $line = collect($report['rows'])->first(fn (array $row) => $row['label'] === $label);

        return $line ? (float) ($line['debit'] ?? 0) - (float) ($line['credit'] ?? 0) : 0.0;
    }

    private function shareholdersAccount(): int
    {
        return (int) DB::table('tbl_account')->where('branch', $this->branch)->where('type', Account::SHAREHOLDERS)->value('id');
    }

    /** The Balance Sheet of this branch: label => [metal, money]. */
    private function balanceSheet(): array
    {
        $number = fn ($value) => (float) preg_replace('/[^0-9.\-]/', '', strip_tags(html_entity_decode((string) $value)));
        $sheet = [];
        $section = '';

        foreach ((new BalanceSheet)->build(null, null) as $row) {
            if (! empty($row['section'])) {
                $section = strip_tags(html_entity_decode((string) $row['type']));

                continue;
            }
            $label = ! empty($row['total']) ? 'TOTAL '.$section : strip_tags(html_entity_decode((string) $row['type']));
            $sheet[$label] = [$number($row[BalanceSheet::metalKey(Metal::GOLD)]), $number($row['currency'])];
        }

        return $sheet;
    }

    // ------------------------------------------------------------------ the shareholder's balance

    public function test_a_debit_party_opening_credits_the_shareholder(): void
    {
        $this->partyOpening(1);

        $shareholder = fetchpartbal($this->shareholder);
        $this->assertEqualsWithDelta(-10, $shareholder[1], 1e-9, 'pure metal');
        $this->assertEqualsWithDelta(-10, $shareholder[6], 1e-9, 'gross metal');
        $this->assertEqualsWithDelta(-1000, $shareholder[2], 1e-9);

        $customer = fetchpartbal($this->customer);
        $this->assertEqualsWithDelta(10, $customer[1], 1e-9);
        $this->assertEqualsWithDelta(1000, $customer[2], 1e-9);
    }

    public function test_a_credit_party_opening_debits_the_shareholder(): void
    {
        $this->partyOpening(0);

        $shareholder = fetchpartbal($this->shareholder);
        $this->assertEqualsWithDelta(10, $shareholder[1], 1e-9);
        $this->assertEqualsWithDelta(1000, $shareholder[2], 1e-9);
    }

    public function test_money_and_metal_can_go_opposite_ways(): void
    {
        $this->partyOpening(1);
        DB::table('tbl_party')->where('id', $this->customer)->update(['metal_opening_creditdebit' => 0]);
        BalanceCache::flush();

        $shareholder = fetchpartbal($this->shareholder);
        $this->assertEqualsWithDelta(10, $shareholder[1], 1e-9, 'a credit in metal debits them');
        $this->assertEqualsWithDelta(-1000, $shareholder[2], 1e-9, 'a debit in money credits them');
    }

    public function test_an_account_opening_takes_the_shareholder_the_other_way(): void
    {
        $this->accountOpening(1500);
        $this->assertEqualsWithDelta(-1500, fetchpartbal($this->shareholder)[2], 1e-9, 'money in the bank: credit');

        $this->accountOpening(-400);
        $this->assertEqualsWithDelta(400, fetchpartbal($this->shareholder)[2], 1e-9, 'an overdraft: debit');
    }

    public function test_it_adds_to_what_the_shareholder_already_holds(): void
    {
        DB::table('tbl_party')->where('id', $this->shareholder)->update(['currency_opening_balance' => 300, 'currency_opening_creditdebit' => 0]);
        $this->partyOpening(1);
        $this->accountOpening(200);

        $this->assertEqualsWithDelta(-300 - 1000 - 200, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_a_foreign_currency_opening_is_converted_at_todays_rate(): void
    {
        DB::table('tbl_account')->where('id', $this->bank)->update(['currency' => $this->usd]);
        $this->accountOpening(100);

        $this->assertEqualsWithDelta(-350, fetchpartbal($this->shareholder)[2], 1e-9, '100 at 3.5 in the AED of the shareholder');
    }

    public function test_it_is_also_converted_into_a_foreign_shareholder(): void
    {
        DB::table('tbl_party')->where('id', $this->shareholder)->update(['currency' => $this->usd]);
        $this->accountOpening(700);

        $this->assertEqualsWithDelta(-200, fetchpartbal($this->shareholder)[2], 1e-9, '700 AED at 3.5');
        $this->assertEqualsWithDelta(-700, fetchaccountbal($this->shareholdersAccount())[1], 1e-9, 'the account is in AED');
    }

    public function test_without_a_from_it_moves_no_shareholder(): void
    {
        DB::table('tbl_party')->where('id', $this->customer)->update(['currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 1]);
        DB::table('tbl_account')->where('id', $this->bank)->update(['currency_opening_balance' => 500]);
        BalanceCache::flush();

        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_an_opening_has_no_date_so_it_counts_on_every_date(): void
    {
        $this->partyOpening(1);

        $this->assertEqualsWithDelta(-1000, fetchpartbal($this->shareholder, '01/01/2000')[2], 1e-9);
    }

    // ------------------------------------------------------------------ Shareholders account

    public function test_the_shareholders_account_moves_with_it(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(500);

        $this->assertEqualsWithDelta(-1500, fetchaccountbal($this->shareholdersAccount())[1], 1e-9);

        // from a date on, an opening is no movement
        $this->assertEqualsWithDelta(0, fetchshareholdersbal($this->branch, '01/02/2026', '28/02/2026'), 1e-9);
    }

    // ------------------------------------------------------------------ Trial Balance

    public function test_the_trial_balance_posts_it_against_the_shareholder_not_opening_equity(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(500);

        $report = (new TrialBalanceService)->build(null, null, $this->branch);

        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta(0, $this->trialBalanceLine('Opening Balance Equity', $report), 0.001);
        $this->assertEqualsWithDelta(-1500, $this->trialBalanceLine(Account::shareholdersLabel($this->branch), $report), 0.001);
        $this->assertEqualsWithDelta(500, $this->trialBalanceLine('From Bank', $report), 0.001);
    }

    public function test_the_trial_balance_keeps_opening_equity_for_an_opening_without_a_from(): void
    {
        DB::table('tbl_account')->where('id', $this->bank)->update(['currency_opening_balance' => 500]);

        $report = (new TrialBalanceService)->build(null, null, $this->branch);

        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta(-500, $this->trialBalanceLine('Opening Balance Equity', $report), 0.001);
    }

    public function test_the_trial_balance_balances_with_foreign_currencies_and_a_from_date(): void
    {
        DB::table('tbl_account')->where('id', $this->bank)->update(['currency' => $this->usd]);
        $this->accountOpening(100);
        $this->partyOpening(0);

        $all = (new TrialBalanceService)->build(null, null, $this->branch);
        $this->assertTrue($all['balanced']);
        $this->assertEqualsWithDelta(1000 - 350, $this->trialBalanceLine(Account::shareholdersLabel($this->branch), $all), 0.001);

        $this->assertTrue((new TrialBalanceService)->build('01/02/2026', '28/02/2026', $this->branch)['balanced']);
    }

    public function test_the_trial_balance_shareholder_line_agrees_with_the_shareholders_account(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(500);

        $this->assertEqualsWithDelta(
            fetchaccountbal($this->shareholdersAccount())[1],
            $this->trialBalanceLine(Account::shareholdersLabel($this->branch)),
            0.001
        );
    }

    // ------------------------------------------------------------------ Balance Sheet

    public function test_the_balance_sheet_total_does_not_move(): void
    {
        $before = $this->balanceSheet();

        $this->partyOpening(1);
        $this->accountOpening(500);

        $after = $this->balanceSheet();

        // the opening and its shareholder cancel out: both sides are on the sheet
        $this->assertEqualsWithDelta($before['TOTAL Difference'][0], $after['TOTAL Difference'][0], 0.01);
        $this->assertEqualsWithDelta($before['TOTAL Difference'][1], $after['TOTAL Difference'][1], 0.01);
        $this->assertEqualsWithDelta($before['TOTAL Capital (Partners & Equities)'][1] + 1500, $after['TOTAL Capital (Partners & Equities)'][1], 0.01);
    }

    // ------------------------------------------------------------------ statements

    public function test_the_filament_statement_lists_it_and_still_adds_up(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(-400);

        $statement = PartyStatement::build($this->shareholder, null, null);
        $rows = collect($statement['rows'])->keyBy('type');

        $this->assertEqualsWithDelta(0, $rows['Opening Balance']['currency_balance'], 1e-9, 'only their own opening');
        $this->assertEqualsWithDelta(1000, $rows['Party Opening']['currency_credit'], 1e-9);
        $this->assertEqualsWithDelta(10, $rows['Party Opening']['metal_credit'], 1e-9);
        $this->assertSame('From Customer', $rows['Party Opening']['reference']);
        $this->assertEqualsWithDelta(400, $rows['Account Opening']['currency_debit'], 1e-9);
        $this->assertSame('From Bank', $rows['Account Opening']['reference']);

        $last = collect($statement['rows'])->last();
        $this->assertEqualsWithDelta($statement['balance'][2], $last['currency_balance'], 0.01);
        $this->assertEqualsWithDelta($statement['balance'][1], $last['metal_balance'], 0.001);
        $this->assertEqualsWithDelta(-600, $statement['balance'][2], 1e-9);
    }

    public function test_with_a_from_date_it_is_brought_forward(): void
    {
        $this->partyOpening(1);

        $statement = PartyStatement::build($this->shareholder, '01/02/2026', null);

        $this->assertCount(1, $statement['rows'], 'only the brought-forward row');
        $this->assertEqualsWithDelta(-1000, $statement['rows'][0]['currency_balance'], 1e-9);
    }

    public function test_the_classic_statement_lists_it(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(-400);

        $response = $this->get('/partystatement?id='.$this->shareholder)->assertOk()->assertSee('Party Opening')->assertSee('From Customer');

        $opening = $response->viewData('opening');
        $rows = collect($response->viewData('rows'))->keyBy('type');

        $this->assertEqualsWithDelta(0, $opening['currency_balance'], 1e-9);
        $this->assertEqualsWithDelta(1000, $rows['Party Opening']['currency_credit'], 1e-9);
        $this->assertEqualsWithDelta(400, $rows['Account Opening']['currency_debit'], 1e-9);
        $this->assertEqualsWithDelta(-600, $response->viewData('balance')[2], 1e-9);
    }

    public function test_the_statement_of_the_party_itself_is_unchanged(): void
    {
        $this->partyOpening(1);

        $statement = PartyStatement::build($this->customer, null, null);

        $this->assertCount(1, $statement['rows']);
        $this->assertEqualsWithDelta(1000, $statement['rows'][0]['currency_balance'], 1e-9);
    }

    // ------------------------------------------------------------------ gold sheet

    public function test_the_gold_sheet_moves_the_shareholder_and_no_metal(): void
    {
        $this->partyOpening(0);

        $gold = app(MetalLedgerService::class)->build(Metal::GOLD, null, null, $this->branch);
        $lines = collect($gold['rows'])->where('type', 'Party Opening');

        $this->assertEqualsWithDelta(0, $gold['closing']['physical'], 1e-9);
        $this->assertEqualsWithDelta(0, $gold['closing']['party'], 1e-9, 'held for the customer, owed by the shareholder');
        $this->assertCount(2, $lines);
        $this->assertEqualsWithDelta(10, $lines->firstWhere('party', $this->customer)['party_amount'], 1e-9);
        $this->assertEqualsWithDelta(-10, $lines->firstWhere('party', $this->shareholder)['party_amount'], 1e-9);
        $this->assertEqualsWithDelta(-(fetchpartbal($this->customer)[1] + fetchpartbal($this->shareholder)[1]), $gold['closing']['party'], 1e-9);
    }

    // ------------------------------------------------------------------ the forms

    public function test_the_filament_party_form_saves_the_from(): void
    {
        Livewire::test(ListParties::class)
            ->callTableAction('opening', Party::query()->findOrFail($this->customer), data: [
                'currency_opening_balance' => 1000, 'currency' => 1, 'currency_opening_creditdebit' => 1,
                'metal_opening_balance' => 10, 'metal_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($this->shareholder, (int) DB::table('tbl_party')->where('id', $this->customer)->value('opening_from_party'));
        BalanceCache::flush();
        $this->assertEqualsWithDelta(-1000, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_the_filament_party_form_requires_the_from_on_a_new_opening(): void
    {
        Livewire::test(ListParties::class)
            ->callTableAction('opening', Party::query()->findOrFail($this->customer), data: [
                'currency_opening_balance' => 1000, 'currency' => 1, 'currency_opening_creditdebit' => 1,
                'metal_opening_balance' => 0, 'metal_opening_creditdebit' => 1, 'opening_from_party' => null,
            ])
            ->assertHasTableActionErrors(['opening_from_party']);

        $this->assertEqualsWithDelta(0, DB::table('tbl_party')->where('id', $this->customer)->value('currency_opening_balance'), 1e-9);
    }

    public function test_the_filament_party_form_does_not_ask_for_it_on_a_zero_opening(): void
    {
        $this->partyOpening(1);

        Livewire::test(ListParties::class)
            ->callTableAction('opening', Party::query()->findOrFail($this->customer), data: [
                'currency_opening_balance' => 0, 'currency' => 1, 'currency_opening_creditdebit' => 1,
                'metal_opening_balance' => 0, 'metal_opening_creditdebit' => 1, 'opening_from_party' => null,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(0, (int) DB::table('tbl_party')->where('id', $this->customer)->value('opening_from_party'), 'nothing left to post');
    }

    public function test_the_filament_party_form_requires_one_on_an_older_opening_too(): void
    {
        // every opening goes into Shareholders: an older one without a From gets one when edited
        DB::table('tbl_party')->where('id', $this->customer)->update(['currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 1]);

        Livewire::test(ListParties::class)
            ->mountTableAction('opening', Party::query()->findOrFail($this->customer))
            ->assertTableActionDataSet(['opening_from_party' => $this->shareholder])
            ->setTableActionData(['currency_opening_balance' => 1200, 'opening_from_party' => null])
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['opening_from_party']);

        $this->assertEqualsWithDelta(1000, DB::table('tbl_party')->where('id', $this->customer)->value('currency_opening_balance'), 1e-9);
    }

    public function test_a_partner_party_is_not_offered_a_from(): void
    {
        Livewire::test(ListParties::class)
            ->callTableAction('opening', Party::query()->findOrFail($this->shareholder), data: [
                'currency_opening_balance' => 500, 'currency' => 1, 'currency_opening_creditdebit' => 0,
                'metal_opening_balance' => 0, 'metal_opening_creditdebit' => 0,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(0, (int) DB::table('tbl_party')->where('id', $this->shareholder)->value('opening_from_party'));
        BalanceCache::flush();
        $this->assertEqualsWithDelta(-500, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_the_filament_account_form_saves_the_from_and_requires_it(): void
    {
        $account = Account::query()->findOrFail($this->bank);

        Livewire::test(ListAccounts::class)
            ->callTableAction('opening', $account, data: ['currency_opening_balance' => -250, 'currency' => 1, 'opening_from_party' => null])
            ->assertHasTableActionErrors(['opening_from_party']);

        Livewire::test(ListAccounts::class)
            ->callTableAction('opening', $account, data: ['currency_opening_balance' => -250, 'currency' => 1, 'opening_from_party' => $this->shareholder])
            ->assertHasNoTableActionErrors();

        $this->assertSame($this->shareholder, (int) DB::table('tbl_account')->where('id', $this->bank)->value('opening_from_party'));
        BalanceCache::flush();
        $this->assertEqualsWithDelta(250, fetchpartbal($this->shareholder)[2], 1e-9);
    }

    public function test_the_classic_party_form_saves_the_from(): void
    {
        $this->post('/modals/modaleditpartyopening', [
            'saveeditpartyopening' => '1', 'editpartyopeningid' => $this->customer, 'currencypartyopening' => 1,
            'currencyopeningbalance' => '1000', 'currencyopeningcreditdebitpartyopening' => 1,
            'metalopeningbalance' => '10', 'metalopeningcreditdebitpartyopening' => 1,
            'openingfrompartyopening' => $this->shareholder,
        ])->assertRedirect();

        $this->assertSame($this->shareholder, (int) DB::table('tbl_party')->where('id', $this->customer)->value('opening_from_party'));
    }

    public function test_the_classic_party_form_refuses_a_new_opening_without_one(): void
    {
        $this->post('/modals/modaleditpartyopening', [
            'saveeditpartyopening' => '1', 'editpartyopeningid' => $this->customer, 'currencypartyopening' => 1,
            'currencyopeningbalance' => '1000', 'currencyopeningcreditdebitpartyopening' => 1,
            'metalopeningbalance' => '0', 'metalopeningcreditdebitpartyopening' => 1,
            'openingfrompartyopening' => '',
        ])->assertRedirect();

        $this->assertEqualsWithDelta(0, DB::table('tbl_party')->where('id', $this->customer)->value('currency_opening_balance'), 1e-9);
    }

    public function test_the_classic_forms_refuse_a_shareholder_of_another_branch(): void
    {
        $other = $this->row('tbl_branch', ['name' => 'Other From Branch']);
        Party::ensureShareholders();

        $this->post('/modals/modaleditaccountopening', [
            'saveeditaccountopening' => '1', 'editaccountopeningid' => $this->bank, 'currencyaccountopening_ao' => 1,
            'currencyopeningbalance_ao' => '500', 'openingfromaccountopening' => Party::defaultShareholder($other),
        ])->assertRedirect();

        $this->assertEqualsWithDelta(0, DB::table('tbl_account')->where('id', $this->bank)->value('currency_opening_balance'), 1e-9);
    }

    public function test_the_classic_account_form_saves_the_from(): void
    {
        $this->post('/modals/modaleditaccountopening', [
            'saveeditaccountopening' => '1', 'editaccountopeningid' => $this->bank, 'currencyaccountopening_ao' => 1,
            'currencyopeningbalance_ao' => '-250', 'openingfromaccountopening' => $this->shareholder,
        ])->assertRedirect();

        $row = DB::table('tbl_account')->where('id', $this->bank)->first();
        $this->assertEqualsWithDelta(-250, $row->currency_opening_balance, 1e-9);
        $this->assertSame($this->shareholder, (int) $row->opening_from_party);
    }

    public function test_the_modals_get_the_shareholders_of_the_branch_and_what_to_start_on(): void
    {
        $party = $this->get('/ajax/ajaxedit?type=5&id='.$this->customer)->assertOk()->json();
        $this->assertContains(['id' => $this->shareholder, 'name' => Party::nameOf($this->shareholder)], $party['shareholders']);
        $this->assertSame($this->shareholder, $party['openingfromdefault'], 'a new opening starts on the default shareholder');
        $this->assertTrue($party['openingfromneeded']);

        $account = $this->get('/ajax/ajaxedit?type=13&id='.$this->bank)->assertOk()->json();
        $this->assertContains(['id' => $this->shareholder, 'name' => Party::nameOf($this->shareholder)], $account['shareholders']);

        $partner = $this->get('/ajax/ajaxedit?type=5&id='.$this->shareholder)->assertOk()->json();
        $this->assertSame([], $partner['shareholders'], 'a partner takes no other shareholder');

        // an older opening without a From starts on the default shareholder and needs one too
        DB::table('tbl_party')->where('id', $this->customer)->update(['currency_opening_balance' => 1000]);
        $older = $this->get('/ajax/ajaxedit?type=5&id='.$this->customer)->assertOk()->json();
        $this->assertSame($this->shareholder, $older['openingfromdefault']);
        $this->assertTrue($older['openingfromneeded']);
    }

    // ------------------------------------------------------------------ the lists

    public function test_both_lists_show_the_from(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(500);
        $name = Party::nameOf($this->shareholder);

        $this->assertSame($name, collect(PartyOpenings::build())->firstWhere('_id', $this->customer)['from']);
        $this->assertSame($name, collect(AccountOpenings::build())->firstWhere('_id', $this->bank)['from']);

        $this->assertSame('-', collect(PartyOpenings::build())->firstWhere('_id', $this->shareholder)['from']);

        $this->get('/partyopenings')->assertOk()->assertSee('<th>From</th>', false)->assertSee($name);
        $this->get('/accountopenings')->assertOk()->assertSee('<th>From</th>', false)->assertSee($name);
    }

    // ------------------------------------------------------------------ guards

    public function test_a_shareholder_named_in_a_from_cannot_be_deleted(): void
    {
        $partner = $this->row('tbl_party', ['party_name' => 'Second Partner', 'contact_number' => '0507770002', 'type' => PartyType::PARTNERS, 'currency' => 1, 'branch' => $this->branch]);

        $this->assertFalse(partyhasrecords($partner));

        $this->accountOpening(500, $partner);
        $this->assertTrue(partyhasrecords($partner), 'an account opening names them');

        $this->accountOpening(0, 0);
        $this->partyOpening(1, $partner);
        $this->assertTrue(partyhasrecords($partner), 'a party opening names them');
    }

    public function test_a_party_with_a_from_stays_in_its_branch(): void
    {
        $this->assertFalse(Party::branchLocked(DB::table('tbl_party')->where('id', $this->customer)->first()));

        $this->partyOpening(1);

        $this->assertTrue(Party::branchLocked(DB::table('tbl_party')->where('id', $this->customer)->first()));
    }

    public function test_the_audit_log_records_the_from(): void
    {
        $this->partyOpening(1);
        $this->accountOpening(500);
        $name = Party::nameOf($this->shareholder);

        $this->assertSame($name, capturePartyOpeningState($this->customer)['from']);
        $this->assertSame($name, captureAccountOpeningState($this->bank)['from']);
    }
}
